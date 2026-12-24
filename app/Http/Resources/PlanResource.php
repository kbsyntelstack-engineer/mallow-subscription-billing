<?php

namespace App\Http\Resources;

use App\Billing\Data\Pricing;
use App\Billing\PlanCatalog;
use App\Models\Plan;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Plan */
class PlanResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Pricing $pricing */
        $pricing = app(PlanCatalog::class)->current($this->id);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'billing_interval' => $this->billing_interval,
            'currency' => $request->attributes->get('merchant')->currency,
            'base_price' => Money::fromMinor($pricing->basePriceMinor),
            'included_units' => $pricing->includedUnits,
            'overage_rate' => Money::fromMicros($pricing->overageRateMicros),
            'archived_at' => $this->archived_at?->toIso8601String(),
        ];
    }
}
