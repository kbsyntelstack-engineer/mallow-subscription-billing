<?php

namespace Tests\Feature\Billing;

use App\Jobs\AggregateMerchantUsage;
use App\Jobs\AggregateUsageChunk;
use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\BillingTestCase;

class AggregationTest extends BillingTestCase
{
    public function test_it_sums_events_per_customer_and_day(): void
    {
        [$a, $b] = Customer::factory()->for($this->merchant)->count(2)->create();
        $this->usage($a, '2026-04-01', 5);
        $this->usage($a, '2026-04-01', 7);
        $this->usage($a, '2026-04-02', 1);
        $this->usage($b, '2026-04-01', 100);

        $this->artisan('usage:aggregate', ['--now' => true])->assertSuccessful();

        $this->assertDaily($a, ['2026-04-01' => [12, 2], '2026-04-02' => [1, 1]]);
        $this->assertDaily($b, ['2026-04-01' => [100, 1]]);
    }

    public function test_running_it_again_does_not_double_count_and_picks_up_late_events(): void
    {
        $customer = Customer::factory()->for($this->merchant)->create();
        $this->usage($customer, '2026-04-01', 5);

        $this->artisan('usage:aggregate', ['--now' => true]);
        $this->artisan('usage:aggregate', ['--now' => true]);
        $this->assertDaily($customer, ['2026-04-01' => [5, 1]]);

        $this->travelToLocal('2026-04-02 11:00');
        $this->usage($customer, '2026-04-01', 3);
        $this->artisan('usage:aggregate', ['--now' => true]);
        $this->assertDaily($customer, ['2026-04-01' => [8, 2]]);
    }

    public function test_older_days_are_only_recomputed_on_request(): void
    {
        $customer = Customer::factory()->for($this->merchant)->create();
        $this->usage($customer, '2026-03-01', 5);

        $this->artisan('usage:aggregate', ['--now' => true]);
        $this->assertDaily($customer, []);

        $this->artisan('usage:aggregate', ['--now' => true, '--from' => '2026-03-01']);
        $this->assertDaily($customer, ['2026-03-01' => [5, 1]]);

        $this->artisan('usage:aggregate', ['--from' => 'yesterday-ish'])->assertExitCode(2);
    }

    public function test_customers_are_processed_in_queued_chunks(): void
    {
        config(['billing.aggregation.customers_per_job' => 2]);
        Customer::factory()->for($this->merchant)->count(5)->create();
        Queue::fake([AggregateUsageChunk::class]);

        AggregateMerchantUsage::dispatchSync($this->merchant->id, '2026-04-01', '2026-04-02');

        Queue::assertPushed(AggregateUsageChunk::class, 3);
    }

    /** @param array<string, array{int, int}> $expected units and event count by day */
    private function assertDaily(Customer $customer, array $expected): void
    {
        $actual = DB::table('daily_usages')->where('customer_id', $customer->id)->orderBy('usage_date')->get()
            ->mapWithKeys(fn (object $row) => [$row->usage_date => [(int) $row->units, (int) $row->events_count]]);

        $this->assertSame($expected, $actual->all());
    }
}
