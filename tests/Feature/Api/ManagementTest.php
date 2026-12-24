<?php

namespace Tests\Feature\Api;

use App\Models\Merchant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Tests\BillingTestCase;

class ManagementTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withToken($this->apiKey());
    }

    public function test_the_whole_journey_from_plan_to_invoice(): void
    {
        $plan = $this->postJson('/api/v1/plans', [
            'name' => 'Growth', 'billing_interval' => 'monthly',
            'base_price' => '3000.00', 'included_units' => 100, 'overage_rate' => '0.5',
        ])->assertCreated()->assertJsonPath('data.overage_rate', '0.500000')->json('data.id');

        $customer = $this->postJson('/api/v1/customers', ['external_id' => 'c-1', 'name' => 'Beta Retail'])
            ->assertCreated()->json('data.id');

        $this->postJson("/api/v1/customers/{$customer}/subscription", ['plan_id' => $plan])
            ->assertCreated()
            ->assertJsonPath('data.current_cycle.billed', ['from' => '2026-04-01', 'until' => '2026-05-01']);

        $this->postJson('/api/v1/usage', ['customer_id' => $customer, 'units' => 150], ['Idempotency-Key' => 'e1'])->assertCreated();

        $this->travelToLocal('2026-05-02 00:05');
        $this->artisan('billing:run', ['--now' => true]);

        $invoice = $this->getJson("/api/v1/invoices?customer_id={$customer}")
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.total', '3025.00')->json('data.0.id');
        $this->getJson("/api/v1/invoices/{$invoice}")->assertJsonPath('data.lines.1.overage_units', 50);
    }

    public function test_plans_are_validated(): void
    {
        $this->plan('Growth');

        $this->postJson('/api/v1/plans', [
            'name' => 'Growth', 'billing_interval' => 'hourly', 'base_price' => '1.999', 'included_units' => -1, 'overage_rate' => 0.1,
        ])->assertJsonValidationErrors(['name', 'billing_interval', 'base_price', 'included_units', 'overage_rate']);
    }

    public function test_a_plan_can_be_repriced_but_not_change_its_interval(): void
    {
        $plan = $this->plan();

        $this->patchJson("/api/v1/plans/{$plan->id}", ['base_price' => '10.50'])
            ->assertOk()->assertJsonPath('data.base_price', '10.50')->assertJsonPath('data.included_units', 3000);
        $this->patchJson("/api/v1/plans/{$plan->id}", ['billing_interval' => 'yearly'])->assertJsonValidationErrors('billing_interval');
    }

    public function test_an_archived_plan_takes_no_new_subscribers(): void
    {
        $customer = $this->subscriber($this->plan());
        $archived = $this->plan('Old');
        $this->deleteJson("/api/v1/plans/{$archived->id}")->assertNoContent();

        $this->putJson("/api/v1/customers/{$customer->id}/subscription", ['plan_id' => $archived->id])
            ->assertUnprocessable()->assertJsonPath('code', 'plan_archived');
    }

    public function test_a_customer_has_one_active_subscription(): void
    {
        $plan = $this->plan();
        $customer = $this->subscriber($plan);
        $url = "/api/v1/customers/{$customer->id}/subscription";

        $this->postJson($url, ['plan_id' => $plan->id])->assertConflict()->assertJsonPath('code', 'already_subscribed');
        $this->putJson($url, ['plan_id' => $plan->id])->assertUnprocessable()->assertJsonPath('code', 'same_plan');

        $this->deleteJson($url)->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.ended_on', '2026-04-02');
        $this->deleteJson($url)->assertNotFound();
        $this->postJson($url, ['plan_id' => $plan->id])->assertConflict()->assertJsonPath('code', 'subscription_ending');

        $this->travelToLocal('2026-04-02 00:00');
        $this->postJson($url, ['plan_id' => $plan->id])->assertCreated();
    }

    public function test_the_database_itself_refuses_a_second_active_subscription(): void
    {
        $customer = $this->subscriber($this->plan());
        $row = fn (string $status) => [
            'merchant_id' => $customer->merchant_id, 'customer_id' => $customer->id,
            'plan_id' => $this->subscriptionOf($customer)->plan_id, 'status' => $status, 'started_on' => '2026-01-01',
        ];

        // Any number of cancelled ones is fine.
        DB::table('subscriptions')->insert([$row('cancelled'), $row('cancelled')]);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('subscriptions')->insert($row('active'));
    }

    public function test_records_of_other_merchants_do_not_exist(): void
    {
        $other = Merchant::factory()->create();
        $plan = $this->plan(merchant: $other);
        $customer = $this->subscriber($plan);
        $mine = $this->subscriber($this->plan());

        $this->travelToLocal('2026-05-02 00:05');
        $this->artisan('billing:run', ['--now' => true]);
        $invoice = $other->invoices()->sole();

        $this->getJson("/api/v1/plans/{$plan->id}")->assertNotFound();
        $this->patchJson("/api/v1/plans/{$plan->id}", ['name' => 'X'])->assertNotFound();
        $this->getJson("/api/v1/customers/{$customer->id}")->assertNotFound();
        $this->deleteJson("/api/v1/customers/{$customer->id}/subscription")->assertNotFound();
        $this->getJson("/api/v1/invoices/{$invoice->id}")->assertNotFound();
        $this->putJson("/api/v1/customers/{$mine->id}/subscription", ['plan_id' => $plan->id])->assertNotFound();
    }
}
