<?php

namespace App\Jobs;

use App\Billing\Data\DateRange;
use App\Billing\UsageAggregator;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AggregateUsageChunk implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    /** @param list<int> $customerIds */
    public function __construct(
        public readonly int $merchantId,
        public readonly array $customerIds,
        public readonly string $from,
        public readonly string $until,
    ) {}

    public function handle(UsageAggregator $aggregator): void
    {
        $aggregator->aggregate($this->merchantId, $this->customerIds, new DateRange(
            CarbonImmutable::parse($this->from, 'UTC'),
            CarbonImmutable::parse($this->until, 'UTC'),
        ));
    }
}
