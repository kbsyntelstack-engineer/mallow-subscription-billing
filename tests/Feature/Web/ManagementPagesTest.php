<?php

namespace Tests\Feature\Web;

use App\Jobs\AggregateMerchantUsage;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Tests\BillingTestCase;

class ManagementPagesTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['merchant_id' => $this->merchant->id]));
    }

    public function test_a_plan_can_be_created_repriced_and_archived(): void
    {
        $this->get('/plans')->assertOk()->assertSee('No plans yet');
        $this->get('/plans/create')->assertOk();
        $this->post('/plans', [
            'name' => 'Growth', 'billing_interval' => 'monthly', 'base_price' => '4999.00', 'included_units' => '40000', 'overage_rate' => '0.08',
        ])->assertRedirect('/plans');

        $plan = Plan::sole();
        $this->get('/plans')->assertSee('Growth')->assertSee('₹4,999.00')->assertSee('40,000');

        $this->patch("/plans/{$plan->id}", ['name' => 'Growth', 'base_price' => '5999.00', 'included_units' => '40000', 'overage_rate' => '0.08'])
            ->assertRedirect("/plans/{$plan->id}/edit");
        $this->get("/plans/{$plan->id}/edit")->assertOk()->assertSeeInOrder(['₹5,999.00', '₹4,999.00']);

        $this->delete("/plans/{$plan->id}")->assertRedirect('/plans');
        $this->get('/plans')->assertSee('Archived');
    }

    public function test_invalid_input_is_explained_on_the_form(): void
    {
        $this->from('/plans/create')->post('/plans', ['name' => '', 'billing_interval' => 'monthly', 'base_price' => 'free'])
            ->assertRedirect('/plans/create')
            ->assertSessionHasErrors(['name', 'base_price', 'included_units', 'overage_rate']);
    }

    public function test_the_life_of_a_customer(): void
    {
        $growth = $this->plan('Growth');
        $scale = $this->plan('Scale', '9000.00', 6000, '0.10');

        $this->get('/customers/create')->assertOk();
        $this->post('/customers', ['name' => 'Beta Retail', 'external_id' => 'c-1', 'email' => 'beta@example.test']);
        $customer = Customer::sole();
        $page = "/customers/{$customer->id}";
        $this->get($page)->assertOk()->assertSee('No active subscription')->assertSee('Start a subscription');

        $this->from($page)->post("{$page}/subscription", ['plan_id' => $growth->id])->assertRedirect($page);
        $this->usage($customer, '2026-04-01', 3200);
        $this->get($page)->assertSee('3,200 of 3,000 included units used')->assertSee('₹100.00');

        $this->travelToLocal('2026-04-16 12:00');
        $this->from($page)->put("{$page}/subscription", ['plan_id' => $scale->id])->assertRedirect($page);
        $this->get($page)->assertSeeInOrder(['1 Apr to 15 Apr', '(15 of 30 days)', '16 Apr to 30 Apr']);

        $this->from($page)->delete("{$page}/subscription")->assertRedirect($page);
        $this->get($page)->assertSee('No active subscription');

        // A broken business rule is shown on the page, not as JSON.
        $this->from($page)->post("{$page}/subscription", ['plan_id' => $growth->id])->assertRedirect($page)->assertSessionHasErrors('billing');
        $this->get('/plans')->assertOk();
    }

    public function test_customers_can_be_searched(): void
    {
        Customer::factory()->for($this->merchant)->create(['name' => 'Beta Retail']);
        Customer::factory()->for($this->merchant)->create(['name' => 'Delta Mart', 'email' => 'x@example.test']);

        $this->get('/customers?search=beta')->assertSee('Beta Retail')->assertDontSee('Delta Mart');
        $this->get('/customers?search=nobody')->assertSee('No customer matches');
    }

    public function test_the_totals_can_be_updated_from_the_dashboard(): void
    {
        Queue::fake();

        $this->post('/dashboard/refresh')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertSee('http-equiv="refresh"', escape: false);
        $this->get('/dashboard')->assertDontSee('http-equiv="refresh"', escape: false);

        Queue::assertPushed(AggregateMerchantUsage::class, fn ($job) => $job->merchantId === $this->merchant->id
            && [$job->from, $job->until] === ['2026-03-31', '2026-04-03']);
    }

    public function test_records_of_other_merchants_do_not_exist(): void
    {
        $plan = $this->plan(merchant: Merchant::factory()->create());
        $customer = $this->subscriber($plan, 'Foreign Customer');

        $this->get('/plans')->assertDontSee($plan->name);
        $this->get('/customers')->assertDontSee('Foreign Customer');
        $this->get("/plans/{$plan->id}/edit")->assertNotFound();
        $this->patch("/plans/{$plan->id}", ['name' => 'X'])->assertNotFound();
        $this->delete("/plans/{$plan->id}")->assertNotFound();
        $this->get("/customers/{$customer->id}")->assertNotFound();
        $this->delete("/customers/{$customer->id}/subscription")->assertNotFound();
        $this->post('/customers/'.Customer::factory()->for($this->merchant)->create()->id.'/subscription', ['plan_id' => $plan->id])->assertNotFound();
    }
}
