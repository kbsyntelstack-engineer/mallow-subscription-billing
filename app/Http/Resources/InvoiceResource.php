<?php

namespace App\Http\Resources;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Invoice */
class InvoiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->displayNumber(),
            'customer_id' => $this->customer_id,
            'currency' => $this->currency,
            'period' => ['from' => $this->period_start->toDateString(), 'until' => $this->period_end->toDateString()],
            'base' => Money::fromMinor($this->base_minor),
            'overage' => Money::fromMinor($this->overage_minor),
            'total' => Money::fromMinor($this->total_minor),
            'issued_at' => $this->issued_at->toIso8601String(),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn (InvoiceLine $line) => [
                'type' => $line->type,
                'description' => $line->description,
                'from' => $line->starts_on->toDateString(),
                'until' => $line->ends_on->toDateString(),
                'billed_days' => $line->billed_days,
                'cycle_days' => $line->cycle_days,
                'used_units' => $line->used_units,
                'included_units' => $line->included_units,
                'overage_units' => $line->overage_units,
                'rate' => Money::fromMicros($line->rate_micros),
                'amount' => Money::fromMinor($line->amount_minor),
            ])),
        ];
    }
}
