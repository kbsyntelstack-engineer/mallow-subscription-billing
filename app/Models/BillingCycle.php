<?php

namespace App\Models;

use App\Billing\Data\DateRange;
use App\Enums\BillingCycleStatus;
use App\Enums\BillingInterval;
use App\Support\AsDate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'merchant_id', 'customer_id', 'subscription_id', 'billing_interval',
    'cycle_start', 'cycle_end', 'service_start', 'service_end', 'ends_at', 'status',
])]
class BillingCycle extends Model
{
    /** @return BelongsTo<Merchant, $this> */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /** @return HasMany<BillingCycleSegment, $this> */
    public function segments(): HasMany
    {
        return $this->hasMany(BillingCycleSegment::class)->orderBy('starts_on');
    }

    /** @return HasOne<Invoice, $this> */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /** Days in the full calendar cycle, whether or not all of it is billed. */
    public function cycleDays(): int
    {
        return (new DateRange($this->cycle_start, $this->cycle_end))->days();
    }

    protected function casts(): array
    {
        return [
            'billing_interval' => BillingInterval::class,
            'cycle_start' => AsDate::class,
            'cycle_end' => AsDate::class,
            'service_start' => AsDate::class,
            'service_end' => AsDate::class,
            'ends_at' => 'datetime',
            'status' => BillingCycleStatus::class,
        ];
    }
}
