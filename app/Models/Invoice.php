<?php

namespace App\Models;

use App\Support\AsDate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'merchant_id', 'customer_id', 'billing_cycle_id', 'number', 'currency', 'period_start', 'period_end',
    'base_minor', 'overage_minor', 'total_minor', 'issued_at',
])]
class Invoice extends Model
{
    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('id');
    }

    public function displayNumber(): string
    {
        return sprintf('INV-%06d', $this->number);
    }

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'period_start' => AsDate::class,
            'period_end' => AsDate::class,
            'base_minor' => 'integer',
            'overage_minor' => 'integer',
            'total_minor' => 'integer',
            'issued_at' => 'datetime',
        ];
    }
}
