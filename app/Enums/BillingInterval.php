<?php

namespace App\Enums;

use App\Billing\Data\DateRange;
use Carbon\CarbonImmutable;

/**
 * Billing cycles are aligned to the calendar, so "started mid-cycle" has a
 * precise meaning: the subscription started after the first day of the window.
 */
enum BillingInterval: string
{
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Yearly = 'yearly';

    public function windowContaining(CarbonImmutable $date): DateRange
    {
        $date = $date->startOfDay();

        return match ($this) {
            self::Monthly => new DateRange($date->startOfMonth(), $date->startOfMonth()->addMonth()),
            self::Quarterly => new DateRange($date->startOfQuarter(), $date->startOfQuarter()->addMonths(3)),
            self::Yearly => new DateRange($date->startOfYear(), $date->startOfYear()->addYear()),
        };
    }
}
