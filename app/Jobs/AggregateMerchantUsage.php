<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Models\Merchant;
use Carbon\CarbonImmutable;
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

    /** Covers every day that can still receive events. */
    public static function forOpenDays(Merchant $merchant): self
    {
        return new self(
            $merchant->id,
            $merchant->dayOf(CarbonImmutable::now()->subHours($merchant->late_arrival_hours + 1))->toDateString(),
            // Tomorrow is included for events stamped slightly ahead around midnight.
            $merchant->today()->addDays(2)->toDateString(),
        );
    }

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
