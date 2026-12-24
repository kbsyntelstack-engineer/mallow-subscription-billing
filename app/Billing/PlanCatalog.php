<?php

namespace App\Billing;

use App\Billing\Data\Pricing;
use App\Billing\Exceptions\BillingException;
use App\Enums\BillingInterval;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\PlanVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Plans and their pricing. The observers of Plan and PlanVersion clear the cached entries.
 */
final class PlanCatalog
{
    public function __construct(private readonly BillingCache $cache) {}

    /** The pricing a new subscriber would get now (cached; for display). */
    public function current(int $planId): Pricing
    {
        return Pricing::fromArray($this->cache->remember(
            BillingCache::plan($planId),
            'plan_ttl',
            fn () => Pricing::fromModel($this->versionAt($planId, CarbonImmutable::now()))->toArray(),
        ));
    }

    /** The pricing of one version (cached; its prices never change). */
    public function version(int $versionId): Pricing
    {
        return Pricing::fromArray($this->cache->remember(
            BillingCache::planVersion($versionId),
            'plan_version_ttl',
            fn () => Pricing::fromModel(PlanVersion::with('plan')->findOrFail($versionId))->toArray(),
        ));
    }

    /**
     * The version in force at an instant. Always read from the database: it
     * decides what a customer is charged, so it must not depend on a cache.
     */
    public function versionAt(int $planId, CarbonImmutable $instant): PlanVersion
    {
        $versions = PlanVersion::with('plan')->where('plan_id', $planId);

        return (clone $versions)->where('effective_at', '<=', $instant)->orderByDesc('version')->first()
            ?? $versions->orderBy('version')->firstOrFail();
    }

    public function create(
        Merchant $merchant,
        string $name,
        BillingInterval $interval,
        int $basePriceMinor,
        int $includedUnits,
        int $overageRateMicros,
    ): Plan {
        return DB::transaction(function () use ($merchant, $name, $interval, $basePriceMinor, $includedUnits, $overageRateMicros) {
            $plan = $merchant->plans()->create(['name' => $name, 'billing_interval' => $interval]);

            $plan->versions()->create([
                'version' => 1,
                'base_price_minor' => $basePriceMinor,
                'included_units' => $includedUnits,
                'overage_rate_micros' => $overageRateMicros,
                'effective_at' => now(),
            ]);

            return $plan;
        });
    }

    /**
     * Rename and/or reprice. A new price adds a version, which subscribers pick
     * up at their next renewal; the running cycle keeps the price it started on.
     *
     * @param  array{base_price_minor?: int, included_units?: int, overage_rate_micros?: int}  $prices
     */
    public function update(Plan $plan, ?string $name, array $prices): Plan
    {
        DB::transaction(function () use ($plan, $name, $prices) {
            // Serialises concurrent updates, so version numbers cannot collide.
            $plan = Plan::lockForUpdate()->findOrFail($plan->id);
            $current = $plan->currentVersion()->firstOrFail();

            if ($name !== null) {
                $plan->update(['name' => $name]);
            }

            // On the loaded version, "dirty" means the submitted price really differs.
            if ($current->fill($prices)->isDirty()) {
                $current->replicate()
                    ->fill(['version' => $current->version + 1, 'effective_at' => now()])
                    ->save();
            }
        });

        return $plan->refresh();
    }

    /** Archived plans take no new subscribers; existing ones keep renewing. */
    public function archive(Plan $plan): void
    {
        $plan->update(['archived_at' => $plan->archived_at ?? now()]);
    }

    public function assertSubscribable(Plan $plan): void
    {
        if ($plan->archived_at !== null) {
            throw new BillingException('plan_archived', 'This plan is archived and accepts no new subscribers.');
        }
    }
}
