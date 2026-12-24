<?php

namespace App\Jobs;

use App\Billing\SubscriptionManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Retrying is harmless: a subscription that is already renewed has nothing due.
 */
class RenewSubscriptionsChunk implements ShouldQueue
{
    use ProcessesIds, Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    /** @param list<int> $subscriptionIds */
    public function __construct(public readonly array $subscriptionIds) {}

    public function handle(SubscriptionManager $service): void
    {
        $this->processEach($this->subscriptionIds, $service->renew(...));
    }
}
