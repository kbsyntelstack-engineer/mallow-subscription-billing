<?php

namespace App\Billing\Data;

use App\Models\BillingCycleSegment;

final readonly class SegmentUsage
{
    public function __construct(
        public BillingCycleSegment $segment,
        public Pricing $pricing,
        public SegmentCharge $charge,
        public int $cycleDays,
    ) {}
}
