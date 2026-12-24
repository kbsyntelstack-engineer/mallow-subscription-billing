<?php

namespace App\Support;

use Brick\Math\BigDecimal;

/**
 * Conversions between decimal strings (API, screens) and stored integers.
 */
final class Money
{
    private const array SYMBOLS = ['INR' => '₹', 'USD' => '$', 'EUR' => '€', 'GBP' => '£'];

    public static function toMinor(string|int $amount): int
    {
        return BigDecimal::of($amount)->withPointMovedRight(2)->toInt();
    }

    public static function fromMinor(int $minor): string
    {
        return (string) BigDecimal::ofUnscaledValue($minor, 2);
    }

    public static function toMicros(string|int $rate): int
    {
        return BigDecimal::of($rate)->withPointMovedRight(6)->toInt();
    }

    public static function fromMicros(int $micros): string
    {
        return (string) BigDecimal::ofUnscaledValue($micros, 6);
    }

    /** A rate for screens and form fields, without trailing zeros: "0.08". */
    public static function rate(int $micros): string
    {
        return (string) BigDecimal::ofUnscaledValue($micros, 6)->strippedOfTrailingZeros();
    }

    /** For screens, e.g. "₹42,600.00". INR uses lakh/crore grouping. */
    public static function display(int $minor, string $currency): string
    {
        [$whole, $fraction] = explode('.', self::fromMinor($minor));

        $grouped = $currency === 'INR'
            ? preg_replace('/(?<=\d)(?=(\d\d)+\d$)/', ',', $whole)
            : number_format((int) $whole);

        return (self::SYMBOLS[$currency] ?? $currency.' ').$grouped.'.'.$fraction;
    }
}
