<?php

namespace App\Models;

use App\Observers\MerchantObserver;
use Carbon\CarbonImmutable;
use Database\Factories\MerchantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(MerchantObserver::class)]
#[Fillable(['name', 'currency', 'timezone', 'usage_rate_limit', 'api_rate_limit', 'late_arrival_hours'])]
class Merchant extends Model
{
    /** @use HasFactory<MerchantFactory> */
    use HasFactory;

    /** @var array<string, int> the standard terms, for merchants without an agreement of their own */
    protected $attributes = [
        'usage_rate_limit' => 120,
        'api_rate_limit' => 300,
        'late_arrival_hours' => 24,
    ];

    /** @return HasMany<Plan, $this> */
    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class);
    }

    /** @return HasMany<Customer, $this> */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<MerchantApiKey, $this> */
    public function apiKeys(): HasMany
    {
        return $this->hasMany(MerchantApiKey::class);
    }

    /** The calendar day at the merchant right now. */
    public function today(): CarbonImmutable
    {
        return $this->dayOf(CarbonImmutable::now());
    }

    /** The merchant's calendar day on which an instant falls. */
    public function dayOf(CarbonImmutable $instant): CarbonImmutable
    {
        return CarbonImmutable::parse($instant->setTimezone($this->timezone)->toDateString(), 'UTC');
    }

    /** The instant (UTC) at which a calendar day begins at the merchant. */
    public function startOfDay(CarbonImmutable $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day->toDateString(), $this->timezone)->utc();
    }

    protected function casts(): array
    {
        return [
            'usage_rate_limit' => 'integer',
            'api_rate_limit' => 'integer',
            'late_arrival_hours' => 'integer',
        ];
    }
}
