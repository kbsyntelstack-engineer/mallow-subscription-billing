<?php

namespace Tests\Feature\Api;

use App\Billing\SubscriptionManager;
use App\Models\Customer;
use App\Models\Merchant;
use Tests\BillingTestCase;

class CustomerUsageTest extends BillingTestCase
{
    public function test_it_reports_each_plan_of_the_cycle_without_waiting_for_the_aggregation(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->usage($customer, '2026-04-10', 1200);
        $this->travelToLocal('2026-04-11 12:00');
        app(SubscriptionManager::class)->changePlan($this->subscriptionOf($customer), $this->plan('Scale', '9000.00', 6000, '0.10'));
        $this->usage($customer, '2026-04-11', 40);

        $this->withToken($this->apiKey())->getJson("/api/v1/customers/{$customer->id}/usage")
            ->assertOk()
            ->assertJsonPath('data.period', ['from' => '2026-04-01', 'until' => '2026-05-01'])
            ->assertJsonPath('data.segments.0.plan_name', 'Growth')
            ->assertJsonPath('data.segments.0.overage_units', 200)
            ->assertJsonPath('data.segments.0.overage', '100.00')
            ->assertJsonPath('data.segments.1.used_units', 40)
            ->assertJsonPath('data.segments.1.included_units', 4000)
            ->assertJsonPath('data.segments.1.plan_included_units', 6000)
            ->assertJsonPath('data.segments.1.billed_days', 20)
            ->assertJsonPath('data.segments.1.cycle_days', 30);
    }

    public function test_it_needs_an_active_subscription_and_the_right_merchant(): void
    {
        $unsubscribed = Customer::factory()->for($this->merchant)->create();
        $foreign = $this->subscriber($this->plan(merchant: Merchant::factory()->create()));

        $this->withToken($this->apiKey())->getJson("/api/v1/customers/{$unsubscribed->id}/usage")->assertNotFound();
        $this->withToken($this->apiKey())->getJson("/api/v1/customers/{$foreign->id}/usage")->assertNotFound();
    }
}
