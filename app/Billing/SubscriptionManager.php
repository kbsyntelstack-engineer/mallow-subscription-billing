<?php

namespace App\Billing;

use App\Billing\Exceptions\BillingException;
use App\Enums\BillingCycleStatus;
use App\Enums\SubscriptionStatus;
use App\Models\BillingCycle;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\PlanVersion;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The life cycle of a subscription and the billing cycles it produces.
 *
 * Invariant: the cycles of a subscription, and the segments within each cycle,
 * cover its days without gaps or overlaps. Every day of usage therefore belongs
 * to exactly one segment and is billed exactly once.
 */
final class SubscriptionManager
{
    public function __construct(
        private readonly PlanCatalog $plans,
        private readonly BillingCache $cache,
    ) {}

    public function subscribe(Customer $customer, Plan $plan): Subscription
    {
        $merchant = $customer->merchant;

        $this->assertSameMerchant($merchant, $plan);
        $this->plans->assertSubscribable($plan);

        $subscription = DB::transaction(function () use ($merchant, $customer, $plan) {
            $today = $merchant->today();

            // No check beforehand: the database allows one active subscription per customer.
            try {
                $subscription = $customer->subscriptions()->create([
                    'merchant_id' => $merchant->id,
                    'plan_id' => $plan->id,
                    'status' => SubscriptionStatus::Active,
                    'started_on' => $today,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new BillingException('already_subscribed', 'The customer already has an active subscription.', 409);
            }

            // The day of a cancellation is still billed to the old subscription. Checked after
            // the insert and with a lock, so a cancellation that just committed is seen.
            if ($customer->subscriptions()->where('ended_on', '>', $today->toDateString())->sharedLock()->exists()) {
                throw new BillingException('subscription_ending', 'The previous subscription runs until the end of today.', 409);
            }

            $this->openCycle($merchant, $subscription, $today, $this->plans->versionAt($plan->id, CarbonImmutable::now()));

            return $subscription;
        }, attempts: 3);

        $this->invalidate($customer);

        return $subscription;
    }

    /**
     * Move to another plan with effect from today (the whole of today).
     *
     * With the same billing interval the running cycle is split into segments.
     * With another interval it ends early and a prorated new cycle begins.
     */
    public function changePlan(Subscription $subscription, Plan $plan): Subscription
    {
        return $this->mutate($subscription, function (Subscription $subscription, Merchant $merchant) use ($plan) {
            $this->assertSameMerchant($merchant, $plan);
            $this->plans->assertSubscribable($plan);

            if ($subscription->plan_id === $plan->id) {
                throw new BillingException('same_plan', 'The subscription is already on this plan.');
            }

            $today = $merchant->today();
            $cycle = $this->renewDueCycles($merchant, $subscription);
            $version = $this->plans->versionAt($plan->id, CarbonImmutable::now());

            $subscription->update(['plan_id' => $plan->id]);

            if ($cycle->billing_interval === $plan->billing_interval) {
                $end = $cycle->service_end;
                $this->endSegments($cycle, $today);
                $cycle->segments()->create(['plan_version_id' => $version->id, 'starts_on' => $today, 'ends_on' => $end]);

                return;
            }

            if ($cycle->service_start->equalTo($today)) {
                // Nothing was billed on the old plan yet: replace the cycle altogether.
                $cycle->segments()->delete();
                $cycle->delete();
            } else {
                $this->endCycle($merchant, $cycle, $today);
            }

            $this->openCycle($merchant, $subscription, $today, $version);
        });
    }

    /** Cancel with effect from the end of today; the cycle is prorated and invoiced. */
    public function cancel(Subscription $subscription): Subscription
    {
        return $this->mutate($subscription, function (Subscription $subscription, Merchant $merchant) {
            $cycle = $this->renewDueCycles($merchant, $subscription);
            $end = $merchant->today()->addDay();

            $this->endCycle($merchant, $cycle, $end);

            $subscription->update([
                'status' => SubscriptionStatus::Cancelled,
                'ended_on' => $end,
                'renews_at' => null,
            ]);
        });
    }

    /** Open the cycles that have become due. Safe to repeat. */
    public function renew(int $subscriptionId): void
    {
        DB::transaction(function () use ($subscriptionId) {
            $subscription = Subscription::with('merchant')->lockForUpdate()->findOrFail($subscriptionId);

            if ($subscription->status === SubscriptionStatus::Active) {
                $this->renewDueCycles($subscription->merchant, $subscription);
            }
        }, attempts: 3);
    }

    /** @param Closure(Subscription, Merchant): void $change */
    private function mutate(Subscription $subscription, Closure $change): Subscription
    {
        DB::transaction(function () use ($subscription, $change) {
            $locked = Subscription::with('merchant')->lockForUpdate()->findOrFail($subscription->id);

            if ($locked->status !== SubscriptionStatus::Active) {
                throw new BillingException('subscription_not_active', 'The subscription is not active.', 409);
            }

            $change($locked, $locked->merchant);
        }, attempts: 3);

        $this->invalidate($subscription->customer);

        return $subscription->refresh();
    }

    /** Catches up on every missed cycle and returns the one containing today. */
    private function renewDueCycles(Merchant $merchant, Subscription $subscription): BillingCycle
    {
        $cycle = $subscription->latestCycle()->firstOrFail();

        while ($cycle->ends_at->lessThanOrEqualTo(now())) {
            $cycle = $this->openCycle(
                $merchant,
                $subscription,
                $cycle->service_end,
                $this->plans->versionAt($subscription->plan_id, $cycle->ends_at),
            );
        }

        return $cycle;
    }

    private function openCycle(Merchant $merchant, Subscription $subscription, CarbonImmutable $start, PlanVersion $version): BillingCycle
    {
        $interval = $version->plan->billing_interval;
        $window = $interval->windowContaining($start);
        $endsAt = $merchant->startOfDay($window->end);

        $cycle = $subscription->billingCycles()->create([
            'merchant_id' => $merchant->id,
            'customer_id' => $subscription->customer_id,
            'billing_interval' => $interval,
            'cycle_start' => $window->start,
            'cycle_end' => $window->end,
            'service_start' => $start,
            'service_end' => $window->end,
            'ends_at' => $endsAt,
            'status' => BillingCycleStatus::Open,
        ]);

        $cycle->segments()->create([
            'plan_version_id' => $version->id,
            'starts_on' => $start,
            'ends_on' => $window->end,
        ]);

        $subscription->update(['renews_at' => $endsAt]);

        return $cycle;
    }

    private function endCycle(Merchant $merchant, BillingCycle $cycle, CarbonImmutable $end): void
    {
        $this->endSegments($cycle, $end);

        $cycle->update(['service_end' => $end, 'ends_at' => $merchant->startOfDay($end)]);
    }

    /** Free the cycle from $from onwards, dropping a segment that would become empty. */
    private function endSegments(BillingCycle $cycle, CarbonImmutable $from): void
    {
        $cycle->segments()->where('starts_on', '>=', $from->toDateString())->delete();
        $cycle->segments()->where('ends_on', '>', $from->toDateString())->update(['ends_on' => $from->toDateString()]);
    }

    private function assertSameMerchant(Merchant $merchant, Plan $plan): void
    {
        if ($plan->merchant_id !== $merchant->id) {
            throw new BillingException('unknown_plan', 'The plan does not belong to this merchant.', 404);
        }
    }

    private function invalidate(Customer $customer): void
    {
        DB::afterCommit(fn () => $this->cache->forget(
            BillingCache::customer($customer->merchant_id, $customer->id),
            BillingCache::dashboard($customer->merchant_id),
        ));
    }
}
