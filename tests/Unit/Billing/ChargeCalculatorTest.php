<?php

namespace Tests\Unit\Billing;

use App\Billing\ChargeCalculator;
use App\Billing\Data\Pricing;
use App\Enums\BillingInterval;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ChargeCalculatorTest extends TestCase
{
    /** Prices in paise, rates in millionths of a rupee. */
    #[DataProvider('charges')]
    public function test_it_prorates_and_prices_overage(
        int $price, int $included, int $rate, int $days, int $cycleDays, int $used,
        int $expectedBase, int $expectedIncluded, int $expectedOverageUnits, int $expectedOverage,
    ): void {
        $charge = (new ChargeCalculator)->charge($this->pricing($price, $included, $rate), $days, $cycleDays, $used);

        $this->assertSame(
            [$expectedBase, $expectedIncluded, $expectedOverageUnits, $expectedOverage],
            [$charge->baseMinor, $charge->includedUnits, $charge->overageUnits, $charge->overageMinor],
        );
        $this->assertSame($expectedBase + $expectedOverage, $charge->totalMinor());
    }

    /** @return array<string, list<int>> */
    public static function charges(): array
    {
        return [
            // price, included, rate, days, cycle, used => base, included, over, overage
            'full cycle without usage' => [300_000, 3000, 500_000, 30, 30, 0, 300_000, 3000, 0, 0],
            'one unit below the allowance' => [300_000, 3000, 500_000, 30, 30, 2999, 300_000, 3000, 0, 0],
            'exactly the allowance' => [300_000, 3000, 500_000, 30, 30, 3000, 300_000, 3000, 0, 0],
            'one unit above the allowance' => [300_000, 3000, 500_000, 30, 30, 3001, 300_000, 3000, 1, 50],
            'half a cycle halves price and allowance' => [300_000, 3000, 500_000, 15, 30, 1600, 150_000, 1500, 100, 5_000],
            'last day of the cycle only' => [300_000, 3000, 500_000, 1, 30, 150, 10_000, 100, 50, 2_500],
            '31 day month rounds the price half up' => [100_000, 0, 0, 10, 31, 0, 32_258, 0, 0, 0],
            '28 day february' => [280_000, 2800, 500_000, 7, 28, 0, 70_000, 700, 0, 0],
            'fractional allowance rounds up' => [0, 1000, 1_000_000, 10, 31, 323, 0, 323, 0, 0],
            'no allowance: every unit is overage' => [0, 0, 20_000, 30, 30, 500, 0, 0, 500, 1_000],
            'free overage' => [300_000, 100, 0, 30, 30, 1_000_000, 300_000, 100, 999_900, 0],
            'rate below one paisa per unit' => [0, 0, 1_500, 30, 30, 1000, 0, 0, 1000, 150],
            'overage of exactly half a paisa rounds up' => [0, 0, 5_000, 30, 30, 1, 0, 0, 1, 1],
            'overage just under half a paisa rounds down' => [0, 0, 4_999, 30, 30, 1, 0, 0, 1, 0],
            'product larger than 64 bits stays exact' => [0, 0, 999_999_999, 30, 30, 90_000_000_000_001, 0, 0, 90_000_000_000_001, 8_999_999_991_000_100_000],
        ];
    }

    #[DataProvider('invalidInput')]
    public function test_it_rejects_impossible_input(int $days, int $cycleDays, int $used): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ChargeCalculator)->charge($this->pricing(1, 1, 1), $days, $cycleDays, $used);
    }

    /** @return array<string, list<int>> */
    public static function invalidInput(): array
    {
        return [
            'no days' => [0, 30, 0],
            'more days than the cycle has' => [31, 30, 0],
            'empty cycle' => [1, 0, 0],
            'negative usage' => [30, 30, -1],
        ];
    }

    private function pricing(int $price, int $included, int $rate): Pricing
    {
        return new Pricing(1, 1, 'Plan', BillingInterval::Monthly, $price, $included, $rate);
    }
}
