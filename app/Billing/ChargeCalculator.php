<?php

namespace App\Billing;

use App\Billing\Data\Pricing;
use App\Billing\Data\SegmentCharge;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * The billing maths, free of any I/O.
 *
 * A segment is a run of days inside one billing cycle on one plan version. Its
 * base price and its allowance are both prorated by days / days in the full
 * cycle, and its usage is measured against its own allowance.
 */
final class ChargeCalculator
{
    /** One minor unit (e.g. a paisa) is 10,000 micros (millionths of the major unit). */
    private const int MICROS_PER_MINOR = 10_000;

    public function charge(Pricing $pricing, int $activeDays, int $cycleDays, int $usedUnits): SegmentCharge
    {
        if ($cycleDays < 1 || $activeDays < 1 || $activeDays > $cycleDays) {
            throw new InvalidArgumentException("Cannot prorate {$activeDays} of {$cycleDays} days.");
        }

        if ($usedUnits < 0) {
            throw new InvalidArgumentException('Usage cannot be negative.');
        }

        $included = $this->includedUnits($pricing, $activeDays, $cycleDays);
        $overage = max(0, $usedUnits - $included);

        return new SegmentCharge(
            baseMinor: $this->ratio($pricing->basePriceMinor, $activeDays, $cycleDays, RoundingMode::HalfUp),
            includedUnits: $included,
            usedUnits: $usedUnits,
            overageUnits: $overage,
            overageMinor: $this->ratio($overage, $pricing->overageRateMicros, self::MICROS_PER_MINOR, RoundingMode::HalfUp),
        );
    }

    /** Fractions of a unit are rounded up, in the customer's favour. */
    public function includedUnits(Pricing $pricing, int $activeDays, int $cycleDays): int
    {
        return $this->ratio($pricing->includedUnits, $activeDays, $cycleDays, RoundingMode::Ceiling);
    }

    /** Arbitrary precision, so a large product never silently becomes a float. */
    private function ratio(int $value, int $multiplier, int $divisor, RoundingMode $rounding): int
    {
        return BigInteger::of($value)->multipliedBy($multiplier)->dividedBy($divisor, $rounding)->toInt();
    }
}
