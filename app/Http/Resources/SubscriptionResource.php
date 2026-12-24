<?php

namespace App\Http\Resources;

use App\Models\BillingCycleSegment;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ranges are half-open: an "until" day is the first day no longer included.
 *
 * @mixin Subscription
 */
class SubscriptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_id' => $this->customer_id,
            'plan_id' => $this->plan_id,
            'status' => $this->status,
            'started_on' => $this->started_on->toDateString(),
            'ended_on' => $this->ended_on?->toDateString(),
            'current_cycle' => $this->whenLoaded('latestCycle', fn () => [
                'cycle' => [
                    'from' => $this->latestCycle->cycle_start->toDateString(),
                    'until' => $this->latestCycle->cycle_end->toDateString(),
                ],
                'billed' => [
                    'from' => $this->latestCycle->service_start->toDateString(),
                    'until' => $this->latestCycle->service_end->toDateString(),
                ],
                'segments' => $this->latestCycle->segments->map(fn (BillingCycleSegment $segment) => [
                    'plan_id' => $segment->planVersion->plan_id,
                    'plan_version' => $segment->planVersion->version,
                    'from' => $segment->starts_on->toDateString(),
                    'until' => $segment->ends_on->toDateString(),
                ]),
            ]),
        ];
    }
}
