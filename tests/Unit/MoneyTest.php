<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_it_converts_decimal_strings_without_loss(): void
    {
        $this->assertSame(1999, Money::toMinor('19.99'));
        $this->assertSame('19.99', Money::fromMinor(1999));
        $this->assertSame('0.05', Money::fromMinor(5));
        $this->assertSame(1, Money::toMicros('0.000001'));
        $this->assertSame('0.050000', Money::fromMicros(50_000));
    }

    #[TestWith([4_260_000, 'INR', '₹42,600.00'])]
    #[TestWith([1_234_567_890, 'INR', '₹1,23,45,678.90'])]
    #[TestWith([99_900, 'INR', '₹999.00'])]
    #[TestWith([1_234_567_890, 'USD', '$12,345,678.90'])]
    public function test_it_formats_for_display(int $minor, string $currency, string $expected): void
    {
        $this->assertSame($expected, Money::display($minor, $currency));
    }
}
