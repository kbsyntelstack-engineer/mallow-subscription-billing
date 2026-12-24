<?php

namespace Tests\Feature\Billing;

use App\Billing\CycleInvoicer;
use App\Billing\PlanCatalog;
use App\Billing\SubscriptionManager;
use App\Enums\BillingInterval;
use App\Jobs\InvoiceBillingCyclesChunk;
use App\Models\BillingCycle;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Merchant;
use App\Models\Plan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use LogicException;
use RuntimeException;
use Tests\BillingTestCase;

/**
 * April 2026 has 30 days. The default plan costs 3000.00 with 3000 included
 * units, so one day is worth 100.00 and 100 units; overage costs 0.50 a unit.
 */
class InvoicingTest extends BillingTestCase
{
    public function test_a_full_cycle_costs_the_base_price(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->usage($customer, '2026-04-30', 3000);

        $this->assertInvoice($this->billApril($customer), base: 300_000, overage: 0);
    }

    public function test_usage_beyond_the_allowance_is_charged(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->usage($customer, '2026-04-01', 2000);
        $this->usage($customer, '2026-04-30', 1001);
        $this->usage($customer, '2026-05-01', 9999); // the next cycle

        $this->assertInvoice($this->billApril($customer), base: 300_000, overage: 50);
    }

    public function test_a_mid_cycle_start_prorates_price_and_allowance(): void
    {
        $this->travelToLocal('2026-04-21 23:30');
        $customer = $this->subscriber($this->plan());
        $this->usage($customer, '2026-04-22', 1100);

        $invoice = $this->billApril($customer);

        // 21 to 30 April: 10 days.
        $this->assertInvoice($invoice, base: 100_000, overage: 5_000);
        $this->assertSame([10, 30, 1000, 100], [
            $invoice->lines[1]->billed_days, $invoice->lines[1]->cycle_days,
            $invoice->lines[1]->included_units, $invoice->lines[1]->overage_units,
        ]);
    }

    public function test_starting_on_the_last_day_bills_one_day(): void
    {
        $this->travelToLocal('2026-04-30 09:00');
        $customer = $this->subscriber($this->plan());

        $this->assertInvoice($this->billApril($customer), base: 10_000, overage: 0);
    }

    public function test_a_plan_change_bills_each_part_on_its_own_terms(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->usage($customer, '2026-04-10', 1200);   // 10 days, allowance 1000: 200 over at 0.50
        $this->usage($customer, '2026-04-11', 4001);   // 20 days, allowance 4000: 1 over at 0.10

        $this->changePlan($customer, $this->plan('Scale', '9000.00', 6000, '0.10'), on: '2026-04-11 15:00');

        $invoice = $this->billApril($customer);
        $this->assertInvoice($invoice, base: 100_000 + 600_000, overage: 10_000 + 10);
        $this->assertCount(4, $invoice->lines);
    }

    public function test_several_changes_on_one_day_count_as_the_last_one(): void
    {
        $customer = $this->subscriber($this->plan());
        $scale = $this->plan('Scale', '9000.00', 6000, '0.10');
        $lite = $this->plan('Lite', '300.00', 0, '1.00');

        $this->changePlan($customer, $scale, on: '2026-04-16 09:00');
        $this->changePlan($customer, $lite, on: '2026-04-16 10:00');

        $this->assertInvoice($this->billApril($customer), base: 150_000 + 15_000, overage: 0);
    }

    public function test_a_change_on_the_first_day_replaces_the_plan(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->changePlan($customer, $this->plan('Lite', '300.00', 0, '1.00'), on: '2026-04-01 18:00');

        $invoice = $this->billApril($customer);
        $this->assertInvoice($invoice, base: 30_000, overage: 0);
        $this->assertCount(2, $invoice->lines);
    }

    public function test_changing_to_another_interval_ends_the_cycle_early(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->usage($customer, '2026-04-15', 1600);
        $yearly = $this->plan('Annual', '36500.00', 0, '1.00', BillingInterval::Yearly);

        $this->changePlan($customer, $yearly, on: '2026-04-16 12:00');

        // 15 of 30 days, allowance 1500, billed right after the change.
        $this->travelToLocal('2026-04-17 00:06');
        $this->artisan('billing:run', ['--now' => true]);
        $this->assertInvoice($this->invoiceOf($customer), base: 150_000, overage: 5_000);

        // 16 April to 31 December: 260 of 365 days.
        $this->travelToLocal('2027-01-03 00:00');
        $this->artisan('billing:run', ['--now' => true]);
        $this->assertInvoice($this->invoiceOf($customer), base: 2_600_000, overage: 0);
    }

    public function test_changing_the_interval_on_the_first_day_leaves_no_empty_cycle(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->changePlan($customer, $this->plan('Annual', interval: BillingInterval::Yearly), on: '2026-04-01 13:00');

        $this->assertSame(BillingInterval::Yearly, BillingCycle::sole()->billing_interval);
    }

    public function test_a_price_change_applies_from_the_next_cycle(): void
    {
        $plan = $this->plan();
        $customer = $this->subscriber($plan);

        $this->travelToLocal('2026-04-10 12:00');
        app(PlanCatalog::class)->update($plan, null, ['base_price_minor' => 500_000]);

        $this->assertInvoice($this->billApril($customer), base: 300_000, overage: 0);

        $this->travelToLocal('2026-06-02 00:06');
        $this->artisan('billing:run', ['--now' => true]);
        $this->assertInvoice($this->invoiceOf($customer), base: 500_000, overage: 0);
    }

    public function test_a_late_renewal_uses_the_price_at_the_start_of_the_cycle(): void
    {
        $plan = $this->plan();
        $customer = $this->subscriber($plan);

        // The scheduler was down over the turn of the month and the price changed meanwhile.
        $this->travelToLocal('2026-05-03 12:00');
        app(PlanCatalog::class)->update($plan, null, ['base_price_minor' => 500_000]);

        $this->travelToLocal('2026-06-02 00:06');
        $this->artisan('billing:run', ['--now' => true]);

        $this->assertSame([300_000, 300_000], $this->invoicesOf($customer)->pluck('base_minor')->all());
    }

    public function test_a_cancellation_is_billed_up_to_and_including_its_day(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->usage($customer, '2026-04-06', 700);
        $this->travelToLocal('2026-04-06 10:00');
        app(SubscriptionManager::class)->cancel($this->subscriptionOf($customer));

        $this->travelToLocal('2026-08-01 00:00');
        $this->artisan('billing:run', ['--now' => true]);

        // 6 days, allowance 600, and nothing after that.
        $this->assertInvoice(Invoice::sole(), base: 60_000, overage: 5_000);
    }

    public function test_it_waits_until_no_more_usage_can_arrive(): void
    {
        $customer = $this->subscriber($this->plan());

        $this->travelToLocal('2026-05-02 00:04');
        $this->artisan('billing:run', ['--now' => true]);
        $this->assertDatabaseCount('invoices', 0);

        $this->travelToLocal('2026-05-02 00:05');
        $this->artisan('billing:run', ['--now' => true]);
        $this->assertDatabaseCount('invoices', 1);

        $this->expectException(LogicException::class);
        app(CycleInvoicer::class)->invoice($this->subscriptionOf($customer)->latestCycle->id);
    }

    public function test_a_cycle_is_invoiced_once(): void
    {
        $customer = $this->subscriber($this->plan());
        $invoice = $this->billApril($customer);

        $this->artisan('billing:run', ['--now' => true]);
        $this->assertTrue(app(CycleInvoicer::class)->invoice($invoice->billing_cycle_id)->is($invoice));
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_missed_cycles_are_caught_up_without_gaps(): void
    {
        $customer = $this->subscriber($this->plan());

        $this->travelToLocal('2026-07-15 12:00');
        $this->artisan('billing:run', ['--now' => true]);

        $this->assertSame(
            ['2026-04-01', '2026-05-01', '2026-06-01', '2026-07-01'],
            BillingCycle::orderBy('id')->get()->map(fn ($cycle) => $cycle->service_start->toDateString())->all(),
        );
        $this->assertSame([1, 2, 3], $this->invoicesOf($customer)->pluck('number')->all());
    }

    public function test_the_cycle_ends_at_the_merchants_midnight(): void
    {
        $merchant = Merchant::factory()->create(['timezone' => 'America/New_York']);
        $this->travelTo('2026-03-01 12:00:00');
        $this->subscriber($this->plan(merchant: $merchant));

        // 1 April 00:00 in New York, after the switch to daylight saving time.
        $this->assertSame('2026-04-01 04:00:00', BillingCycle::sole()->ends_at->toDateTimeString());
    }

    public function test_invoice_numbers_are_per_merchant(): void
    {
        $other = Merchant::factory()->create();
        $this->subscriber($this->plan());
        $this->subscriber($this->plan('Other'));
        $this->subscriber($this->plan(merchant: $other));

        $this->travelToLocal('2026-05-02 00:05');
        $this->artisan('billing:run', ['--now' => true]);

        $this->assertSame([1, 2], $this->merchant->invoices()->orderBy('number')->pluck('number')->all());
        $this->assertSame([1], $other->invoices()->pluck('number')->all());
    }

    public function test_one_broken_cycle_does_not_block_the_others(): void
    {
        Exceptions::fake();
        $broken = $this->subscriber($this->plan());
        $healthy = $this->subscriber($this->plan('Other'));
        $brokenCycle = $this->subscriptionOf($broken)->latestCycle;
        // Overlong segment: impossible to prorate.
        $brokenCycle->segments()->update(['ends_on' => '2026-09-01']);
        $this->travelToLocal('2026-05-02 00:05');

        try {
            InvoiceBillingCyclesChunk::dispatchSync([$brokenCycle->id, $this->subscriptionOf($healthy)->latestCycle->id]);
            $this->fail('The job must fail so that it is retried.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString((string) $brokenCycle->id, $e->getMessage());
        }

        $this->assertSame($healthy->id, Invoice::sole()->customer_id);
        // The number of the failed invoice was not used up.
        $this->assertSame(1, (int) DB::table('invoice_sequences')->value('last_number'));
    }

    private function changePlan(Customer $customer, Plan $plan, string $on): void
    {
        $this->travelToLocal($on);
        app(SubscriptionManager::class)->changePlan($this->subscriptionOf($customer), $plan);
    }

    private function billApril(Customer $customer): Invoice
    {
        $this->travelToLocal('2026-05-02 00:05');
        $this->artisan('billing:run', ['--now' => true])->assertSuccessful();

        return $this->invoiceOf($customer);
    }

    private function invoiceOf(Customer $customer): Invoice
    {
        return $this->invoicesOf($customer)->last();
    }

    private function invoicesOf(Customer $customer)
    {
        return Invoice::with('lines')->where('customer_id', $customer->id)->orderBy('id')->get();
    }

    private function assertInvoice(Invoice $invoice, int $base, int $overage): void
    {
        $this->assertSame([$base, $overage, $base + $overage], [$invoice->base_minor, $invoice->overage_minor, $invoice->total_minor]);
        $this->assertSame($invoice->total_minor, (int) $invoice->lines->sum('amount_minor'), 'The lines must add up to the total.');
    }
}
