<?php

namespace App\Models;

use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Observers\PlanObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[ObservedBy(PlanObserver::class)]
#[Fillable(['merchant_id', 'name', 'billing_interval', 'archived_at'])]
class Plan extends Model
{
    /** @return BelongsTo<Merchant, $this> */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /** @return HasMany<PlanVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(PlanVersion::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function activeSubscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class)->where('status', SubscriptionStatus::Active);
    }

    /** @return HasOne<PlanVersion, $this> */
    public function currentVersion(): HasOne
    {
        return $this->hasOne(PlanVersion::class)->ofMany('version', 'max');
    }

    protected function casts(): array
    {
        return ['billing_interval' => BillingInterval::class, 'archived_at' => 'datetime'];
    }
}
