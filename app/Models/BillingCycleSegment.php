<?php

namespace App\Models;

use App\Billing\Data\DateRange;
use App\Support\AsDate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['billing_cycle_id', 'plan_version_id', 'starts_on', 'ends_on'])]
class BillingCycleSegment extends Model
{
    /** @return BelongsTo<PlanVersion, $this> */
    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    public function days(): int
    {
        return (new DateRange($this->starts_on, $this->ends_on))->days();
    }

    protected function casts(): array
    {
        return ['starts_on' => AsDate::class, 'ends_on' => AsDate::class];
    }
}
