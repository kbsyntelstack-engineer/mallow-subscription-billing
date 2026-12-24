<?php

namespace App\Http\Resources;

use App\Billing\Data\SegmentUsage;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SegmentUsage */
class SegmentUsageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'plan_id' => $this->pricing->planId,
            'plan_name' => $this->pricing->planName,
            'from' => $this->segment->starts_on->toDateString(),
            'until' => $this->segment->ends_on->toDateString(),
            'billed_days' => $this->segment->days(),
            'cycle_days' => $this->cycleDays,
            'used_units' => $this->charge->usedUnits,
            'included_units' => $this->charge->includedUnits,
            // The allowance for a full cycle, before proration.
            'plan_included_units' => $this->pricing->includedUnits,
            'overage_units' => $this->charge->overageUnits,
            'base' => Money::fromMinor($this->charge->baseMinor),
            'overage' => Money::fromMinor($this->charge->overageMinor),
        ];
    }
}
