<?php

namespace App\Jobs;

use App\Models\Customer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;

/**
 * Splits a merchant's customers into chunks that are aggregated independently.
 */
class AggregateMerchantUsage implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 600;

    /** @param string $from first day; $until is exclusive (both Y-m-d) */
    public function __construct(
        public readonly int $merchantId,
        public readonly string $from,
        public readonly string $until,
    ) {}

    public function uniqueId(): string
    {
        return "{$this->merchantId}:{$this->from}:{$this->until}";
    }

    public function handle(): void
    {
        Customer::where('merchant_id', $this->merchantId)
            ->select('id')
            ->chunkById(
                (int) config('billing.aggregation.customers_per_job'),
                fn (Collection $customers) => AggregateUsageChunk::dispatch(
                    $this->merchantId,
                    $customers->pluck('id')->all(),
                    $this->from,
                    $this->until,
                ),
            );
    }
}
