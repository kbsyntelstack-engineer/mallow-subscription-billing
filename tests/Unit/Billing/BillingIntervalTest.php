<?php

namespace Tests\Unit\Billing;

use App\Enums\BillingInterval;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class BillingIntervalTest extends TestCase
{
    #[TestWith([BillingInterval::Monthly, '2026-01-31', '2026-01-01', '2026-02-01', 31])]
    #[TestWith([BillingInterval::Monthly, '2028-02-29', '2028-02-01', '2028-03-01', 29])]
    #[TestWith([BillingInterval::Monthly, '2026-12-31', '2026-12-01', '2027-01-01', 31])]
    #[TestWith([BillingInterval::Quarterly, '2026-05-15', '2026-04-01', '2026-07-01', 91])]
    #[TestWith([BillingInterval::Yearly, '2028-07-01', '2028-01-01', '2029-01-01', 366])]
    public function test_windows_follow_the_calendar(BillingInterval $interval, string $day, string $start, string $end, int $days): void
    {
        $window = $interval->windowContaining(CarbonImmutable::parse($day, 'UTC'));

        $this->assertSame([$start, $end, $days], [$window->start->toDateString(), $window->end->toDateString(), $window->days()]);
    }
}
