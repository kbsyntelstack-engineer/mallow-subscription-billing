<?php

namespace App\Billing\Data;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A half-open range of calendar days: the start is included, the end is not.
 */
final readonly class DateRange
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {
        if ($end->lessThan($start)) {
            throw new InvalidArgumentException('A date range cannot end before it starts.');
        }
    }

    public function days(): int
    {
        return (int) round($this->start->diffInDays($this->end));
    }
}
