<?php

namespace App\Billing;

use App\Billing\Data\RecordedUsage;
use App\Billing\Exceptions\BillingException;
use App\Enums\BillingCycleStatus;
use App\Models\BillingCycle;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The ingestion hot path. With a warm cache it costs a single INSERT.
 *
 * Idempotency rests on the unique index alone: no read-before-write, so two
 * simultaneous retries cannot both get through.
 */
final class UsageRecorder
{
    public function __construct(private readonly BillingCache $cache) {}

    /** @param CarbonImmutable|null $occurredAt null means now */
    public function record(
        Merchant $merchant,
        int $customerId,
        string $idempotencyKey,
        int $units,
        ?CarbonImmutable $occurredAt,
    ): RecordedUsage {
        $now = CarbonImmutable::now();
        $instant = ($occurredAt ?? $now)->utc()->startOfSecond();
        $usageDate = $merchant->dayOf($instant)->toDateString();

        $event = [
            'customer_id' => $customerId,
            'units' => $units,
            'usage_date' => $usageDate,
            'occurred_at' => $instant->toDateTimeString(),
        ];

        try {
            $this->assertAcceptable($merchant, $customerId, $instant, $usageDate, $now);
        } catch (BillingException $rejection) {
            // A late retry of an event that was accepted in time is still a success.
            return $this->replay($merchant, $idempotencyKey, $event, $occurredAt !== null) ?? throw $rejection;
        }

        try {
            $id = DB::table('usage_events')->insertGetId([
                ...$event,
                'merchant_id' => $merchant->id,
                'idempotency_key' => $idempotencyKey,
                'created_at' => $now->toDateTimeString(),
            ]);
        } catch (UniqueConstraintViolationException $e) {
            return $this->replay($merchant, $idempotencyKey, $event, $occurredAt !== null) ?? throw $e;
        }

        return new RecordedUsage(['id' => (int) $id, ...$event], replayed: false);
    }

    private function assertAcceptable(Merchant $merchant, int $customerId, CarbonImmutable $instant, string $usageDate, CarbonImmutable $now): void
    {
        if ($instant->greaterThan($now->addMinutes((int) config('billing.usage.future_tolerance_minutes')))) {
            throw new BillingException('event_in_future', 'The event lies in the future.');
        }

        $hours = $merchant->late_arrival_hours;

        if ($instant->lessThan($now->subHours($hours)->startOfSecond())) {
            throw new BillingException('event_too_old', "Events are accepted up to {$hours} hours after they occurred.");
        }

        // Only possible after the merchant's window was extended. Events of today skip the query.
        if ($usageDate < $merchant->dayOf($now)->toDateString() && $this->isInvoiced($merchant, $customerId, $usageDate)) {
            throw new BillingException('already_invoiced', 'The billing cycle of this event has already been invoiced.');
        }

        if ($this->isSubscribed($this->customer($merchant, $customerId), $usageDate)) {
            return;
        }

        // Losing billable usage to a stale cache entry would be costly, so a
        // rejection is always confirmed against the database first.
        $this->cache->forget(BillingCache::customer($merchant->id, $customerId));
        $customer = $this->customer($merchant, $customerId)
            ?? throw new BillingException('unknown_customer', 'The customer does not exist.', 404);

        if (! $this->isSubscribed($customer, $usageDate)) {
            throw new BillingException('not_subscribed', 'The customer had no subscription on the day of the event.');
        }
    }

    private function isInvoiced(Merchant $merchant, int $customerId, string $usageDate): bool
    {
        return BillingCycle::where('merchant_id', $merchant->id)
            ->where('customer_id', $customerId)
            ->where('status', BillingCycleStatus::Invoiced)
            ->where('service_start', '<=', $usageDate)
            ->where('service_end', '>', $usageDate)
            ->exists();
    }

    /** @param array{subscribed: list<array{string, string|null}>}|null $customer */
    private function isSubscribed(?array $customer, string $usageDate): bool
    {
        return array_any(
            $customer['subscribed'] ?? [],
            fn (array $range) => $usageDate >= $range[0] && ($range[1] === null || $usageDate < $range[1]),
        );
    }

    /**
     * @return array{subscribed: list<array{string, string|null}>}|null
     */
    private function customer(Merchant $merchant, int $customerId): ?array
    {
        return $this->cache->remember(BillingCache::customer($merchant->id, $customerId), 'customer_ttl', function () use ($merchant, $customerId) {
            if (! Customer::whereKey($customerId)->where('merchant_id', $merchant->id)->exists()) {
                return null;
            }

            return [
                'subscribed' => Subscription::where('customer_id', $customerId)
                    ->orderByDesc('started_on')
                    ->get(['started_on', 'ended_on'])
                    ->map(fn (Subscription $s) => [$s->started_on->toDateString(), $s->ended_on?->toDateString()])
                    ->all(),
            ];
        });
    }

    /** @param array{customer_id: int, units: int, usage_date: string, occurred_at: string} $event */
    private function replay(Merchant $merchant, string $idempotencyKey, array $event, bool $compareTime): ?RecordedUsage
    {
        $original = DB::table('usage_events')
            ->where('merchant_id', $merchant->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first(['id', 'customer_id', 'units', 'usage_date', 'occurred_at']);

        if ($original === null) {
            return null;
        }

        $same = (int) $original->customer_id === $event['customer_id']
            && (int) $original->units === $event['units']
            && (! $compareTime || $original->occurred_at === $event['occurred_at']);

        if (! $same) {
            throw new BillingException('idempotency_conflict', 'This idempotency key was already used for a different event.', 409);
        }

        return new RecordedUsage([
            'id' => (int) $original->id,
            'customer_id' => (int) $original->customer_id,
            'units' => (int) $original->units,
            'usage_date' => $original->usage_date,
            'occurred_at' => $original->occurred_at,
        ], replayed: true);
    }
}
