<?php

namespace App\Billing;

use App\Billing\Data\DateRange;
use Illuminate\Support\Facades\DB;

/**
 * Rolls raw usage events up into one row per customer per day.
 *
 * Totals are recomputed from the events and written as absolute values, never
 * incremented. Running it twice, or retrying after a crash, changes nothing.
 */
final class UsageAggregator
{
    public function __construct(private readonly BillingCache $cache) {}

    /** @param list<int> $customerIds */
    public function aggregate(int $merchantId, array $customerIds, DateRange $days): int
    {
        // A plain read followed by an upsert: INSERT ... SELECT would take
        // shared locks on usage_events and stall ingestion.
        $rows = DB::table('usage_events')
            ->selectRaw('customer_id, usage_date, SUM(units) AS units, COUNT(*) AS events_count')
            ->whereIn('customer_id', $customerIds)
            ->where('usage_date', '>=', $days->start->toDateString())
            ->where('usage_date', '<', $days->end->toDateString())
            ->groupBy('customer_id', 'usage_date')
            ->get();

        $now = now()->toDateTimeString();

        foreach ($rows->chunk((int) config('billing.aggregation.rows_per_upsert')) as $chunk) {
            DB::table('daily_usages')->upsert(
                $chunk->map(fn (object $row) => [
                    'merchant_id' => $merchantId,
                    'customer_id' => $row->customer_id,
                    'usage_date' => $row->usage_date,
                    'units' => $row->units,
                    'events_count' => $row->events_count,
                    'aggregated_at' => $now,
                ])->values()->all(),
                ['customer_id', 'usage_date'],
                ['units', 'events_count', 'aggregated_at'],
            );
        }

        $this->cache->forget(BillingCache::dashboard($merchantId));

        return $rows->count();
    }
}
