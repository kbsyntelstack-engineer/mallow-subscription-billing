<?php

namespace App\Observers;

use App\Billing\BillingCache;
use App\Models\PlanVersion;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * A new price is a new version and does not touch the plan, so PlanObserver would not notice it.
 */
class PlanVersionObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private readonly BillingCache $cache) {}

    public function saved(PlanVersion $version): void
    {
        $this->forget($version);
    }

    public function deleted(PlanVersion $version): void
    {
        $this->forget($version);
    }

    private function forget(PlanVersion $version): void
    {
        $this->cache->forget(BillingCache::plan($version->plan_id), BillingCache::planVersion($version->id));
    }
}
