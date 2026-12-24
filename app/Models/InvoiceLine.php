<?php

namespace App\Models;

use App\Enums\InvoiceLineType;
use App\Support\AsDate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'invoice_id', 'plan_version_id', 'type', 'description', 'starts_on', 'ends_on', 'billed_days', 'cycle_days',
    'used_units', 'included_units', 'overage_units', 'rate_micros', 'amount_minor',
])]
class InvoiceLine extends Model
{
    protected function casts(): array
    {
        return [
            'type' => InvoiceLineType::class,
            'starts_on' => AsDate::class,
            'ends_on' => AsDate::class,
            'billed_days' => 'integer',
            'cycle_days' => 'integer',
            'used_units' => 'integer',
            'included_units' => 'integer',
            'overage_units' => 'integer',
            'rate_micros' => 'integer',
            'amount_minor' => 'integer',
        ];
    }
}
