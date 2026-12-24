<?php

namespace App\Observers;

use App\Billing\BillingCache;
use App\Models\Merchant;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class MerchantObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private readonly BillingCache $cache) {}

    public function saved(Merchant $merchant): void
    {
        $this->forget($merchant);
    }

    public function deleted(Merchant $merchant): void
    {
        $this->forget($merchant);
    }

    private function forget(Merchant $merchant): void
    {
        $this->cache->forget(BillingCache::merchant($merchant->id), BillingCache::dashboard($merchant->id));
    }
}
