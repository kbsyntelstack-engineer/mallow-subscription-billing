<?php

namespace App\Models;

use App\Observers\PlanVersionObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(PlanVersionObserver::class)]
#[Fillable(['plan_id', 'version', 'base_price_minor', 'included_units', 'overage_rate_micros', 'effective_at'])]
class PlanVersion extends Model
{
    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'base_price_minor' => 'integer',
            'included_units' => 'integer',
            'overage_rate_micros' => 'integer',
            'effective_at' => 'datetime',
        ];
    }
}
