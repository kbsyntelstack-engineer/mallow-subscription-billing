<?php

namespace App\Observers;

use App\Billing\BillingCache;
use App\Models\Plan;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Runs after the commit: earlier, a concurrent reader could put the old row back into the cache.
 */
class PlanObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private readonly BillingCache $cache) {}

    public function saved(Plan $plan): void
    {
        $this->forget($plan);
    }

    public function deleted(Plan $plan): void
    {
        $this->forget($plan);
    }

    private function forget(Plan $plan): void
    {
        $this->cache->forget(
            BillingCache::plan($plan->id),
            BillingCache::dashboard($plan->merchant_id),
            // The plan's name is cached with each of its versions.
            ...$plan->versions()->pluck('id')->map(fn (int $id) => BillingCache::planVersion($id)),
        );
    }
}
