<?php

namespace App\Billing;

use App\Billing\Data\SegmentUsage;
use App\Models\BillingCycle;
use App\Models\BillingCycleSegment;
use Illuminate\Support\Facades\DB;

/**
 * What one customer has used in a billing cycle, and what it costs so far.
 *
 * Unlike the dashboard this reads the raw events, so it is always up to date.
 * For a single customer the covering index makes that cheap.
 */
final class CustomerUsage
{
    public function __construct(
        private readonly PlanCatalog $plans,
        private readonly ChargeCalculator $calculator,
    ) {}

    /** @return list<SegmentUsage> one per plan used in the cycle, oldest first */
    public function of(BillingCycle $cycle): array
    {
        return $cycle->segments->map(function (BillingCycleSegment $segment) use ($cycle) {
            $pricing = $this->plans->version($segment->plan_version_id);

            $used = (int) DB::table('usage_events')
                ->where('customer_id', $cycle->customer_id)
                ->where('usage_date', '>=', $segment->starts_on->toDateString())
                ->where('usage_date', '<', $segment->ends_on->toDateString())
                ->sum('units');

            return new SegmentUsage(
                $segment,
                $pricing,
                $this->calculator->charge($pricing, $segment->days(), $cycle->cycleDays(), $used),
                $cycle->cycleDays(),
            );
        })->all();
    }
}
