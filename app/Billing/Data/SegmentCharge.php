<?php

namespace App\Billing\Data;

final readonly class SegmentCharge
{
    public function __construct(
        public int $baseMinor,
        public int $includedUnits,
        public int $usedUnits,
        public int $overageUnits,
        public int $overageMinor,
    ) {}

    public function totalMinor(): int
    {
        return $this->baseMinor + $this->overageMinor;
    }
}
