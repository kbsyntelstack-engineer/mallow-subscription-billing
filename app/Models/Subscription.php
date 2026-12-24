<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Support\AsDate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['merchant_id', 'customer_id', 'plan_id', 'status', 'started_on', 'ended_on', 'renews_at'])]
class Subscription extends Model
{
    /** @return BelongsTo<Merchant, $this> */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return HasMany<BillingCycle, $this> */
    public function billingCycles(): HasMany
    {
        return $this->hasMany(BillingCycle::class);
    }

    /** @return HasOne<BillingCycle, $this> */
    public function latestCycle(): HasOne
    {
        return $this->hasOne(BillingCycle::class)->ofMany('service_start', 'max');
    }

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'started_on' => AsDate::class,
            'ended_on' => AsDate::class,
            'renews_at' => 'datetime',
        ];
    }
}
