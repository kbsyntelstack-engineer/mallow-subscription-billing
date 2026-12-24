<?php

namespace Tests\Feature\Api;

use App\Billing\SubscriptionManager;
use App\Models\Merchant;
use Illuminate\Testing\TestResponse;
use Tests\BillingTestCase;

class DashboardTest extends BillingTestCase
{
    public function test_it_lists_the_top_five_customers_of_this_month(): void
    {
        $plan = $this->plan();

        foreach ([10, 60, 30, 50, 20, 40] as $units) {
            $customer = $this->subscriber($plan, "Customer {$units}");
            $this->usage($customer, '2026-04-01', $units);
            $this->usage($customer, '2026-03-31', 1000 - $units);
        }

        $this->dashboard()
            ->assertJsonPath('data.top_customers.*.units', [60, 50, 40, 30, 20])
            ->assertJsonPath('data.top_customers.0.name', 'Customer 60')
            ->assertJsonPath('data.subscribed_customers', 6)
            ->assertJsonPath('data.top_customers.0.included_units', 3000)
            ->assertJsonPath('data.top_customers.0.allowance_used_percent', 2);
    }

    public function test_it_projects_overage_from_the_daily_average(): void
    {
        $customer = $this->subscriber($this->plan()); // 3000 included, 0.50 per unit
        $this->subscriber($this->plan('Idle'));

        $this->travelToLocal('2026-04-10 12:00');
        $this->usage($customer, '2026-04-05', 1500); // 150 a day: 4500 by the end of April

        $this->dashboard()
            ->assertJsonPath('data.current_cycle.used_units', 1500)
            ->assertJsonPath('data.current_cycle.included_units', 6000)
            ->assertJsonPath('data.current_cycle.accrued_overage', '0.00')
            ->assertJsonPath('data.current_cycle.projected_overage_revenue', '750.00');
    }

    public function test_the_projection_keeps_finished_segments_as_they_are(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->usage($customer, '2026-04-03', 1200); // 200 over the 1000 of the first ten days: 100.00

        $this->travelToLocal('2026-04-11 12:00');
        app(SubscriptionManager::class)->changePlan($this->subscriptionOf($customer), $this->plan('Scale', '9000.00', 6000, '0.10'));
        $this->usage($customer, '2026-04-11', 300); // 20 days: 6000 projected, 4000 included, 200.00

        $this->dashboard()
            ->assertJsonPath('data.current_cycle.accrued_overage', '100.00')
            ->assertJsonPath('data.current_cycle.projected_overage_revenue', '300.00')
            ->assertJsonPath('data.active_plans.*.name', ['Scale'])
            ->assertJsonPath('data.active_plans.0.subscribers', 1);
    }

    public function test_on_the_last_day_the_projection_equals_the_actual_overage(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->usage($customer, '2026-04-05', 3100);
        $this->travelToLocal('2026-04-30 12:00');

        $this->dashboard()
            ->assertJsonPath('data.current_cycle.accrued_overage', '50.00')
            ->assertJsonPath('data.current_cycle.projected_overage_revenue', '50.00')
            ->assertJsonPath('data.active_plans.0.subscribers', 1);
    }

    public function test_it_reports_customers_whose_usage_fell_by_more_than_half(): void
    {
        $plan = $this->plan();
        $usage = [
            'Dropped' => [100, 38],
            'Exactly half' => [100, 50],
            'Stopped' => [100, 0],
            'Growing' => [100, 200],
            'New' => [0, 10],
            'Left' => [100, 0],
        ];

        foreach ($usage as $name => [$previous, $current]) {
            $customers[$name] = $this->subscriber($plan, $name);
            $previous && $this->usage($customers[$name], '2026-04-05', $previous);
            $this->usage($customers[$name], '2026-04-25', 5000); // after the compared days
            $current && $this->usage($customers[$name], '2026-05-05', $current);
            $this->usage($customers[$name], '2026-05-11', 1);  // today is incomplete
        }

        $this->travelToLocal('2026-05-10 12:00');
        app(SubscriptionManager::class)->cancel($this->subscriptionOf($customers['Left']));
        $this->travelToLocal('2026-05-11 12:00');

        $this->dashboard()
            ->assertJsonPath('data.churn_risk.compared.current', ['2026-05-01', '2026-05-10'])
            ->assertJsonPath('data.churn_risk.compared.previous', ['2026-04-01', '2026-04-10'])
            ->assertJsonPath('data.churn_risk.total', 2)
            ->assertJsonPath('data.churn_risk.customers.*.name', ['Stopped', 'Dropped'])
            ->assertJsonPath('data.churn_risk.customers.*.drop_percent', [100, 62]);
    }

    public function test_on_the_first_of_a_month_the_two_finished_months_are_compared(): void
    {
        $this->travelToLocal('2026-05-01 08:00');
        $this->dashboard()
            ->assertJsonPath('data.churn_risk.compared.current', ['2026-04-01', '2026-04-30'])
            ->assertJsonPath('data.churn_risk.compared.previous', ['2026-03-01', '2026-03-31']);
    }

    public function test_a_long_month_is_compared_with_all_of_a_short_one(): void
    {
        $this->travelToLocal('2027-03-31 08:00');
        $this->dashboard()
            ->assertJsonPath('data.churn_risk.compared.current', ['2027-03-01', '2027-03-30'])
            ->assertJsonPath('data.churn_risk.compared.previous', ['2027-02-01', '2027-02-28']);
    }

    public function test_the_trend_covers_thirty_days_including_quiet_ones(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->usage($customer, '2026-04-01', 7);

        $days = $this->dashboard()->json('data.daily_usage');

        $this->assertCount(30, $days);
        $this->assertSame(['date' => '2026-03-03', 'units' => 0], $days[0]);
        $this->assertSame(['date' => '2026-04-01', 'units' => 7], $days[29]);
    }

    public function test_an_empty_merchant_has_an_empty_dashboard(): void
    {
        $this->dashboard()
            ->assertJsonPath('data.top_customers', [])
            ->assertJsonPath('data.current_cycle.projected_overage_revenue', '0.00');
    }

    public function test_aggregation_refreshes_the_cached_dashboard(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->dashboard()->assertJsonPath('data.current_cycle.used_units', 0);

        $this->usage($customer, '2026-04-01', 7);
        $this->dashboard()->assertJsonPath('data.current_cycle.used_units', 7);
    }

    public function test_a_merchant_sees_only_its_own_dashboard(): void
    {
        $other = Merchant::factory()->create();
        $this->usage($this->subscriber($this->plan(merchant: $other)), '2026-04-01', 7);

        $this->dashboard()->assertJsonPath('data.current_cycle.used_units', 0);
        $this->withToken($this->apiKey())->getJson("/api/v1/merchants/{$other->id}/dashboard")->assertNotFound();
        $this->withToken('nope')->getJson("/api/v1/merchants/{$other->id}/dashboard")->assertUnauthorized();
    }

    private function dashboard(): TestResponse
    {
        $this->artisan('usage:aggregate', ['--now' => true, '--from' => '2026-01-01']);

        return $this->withToken($this->apiKey())->getJson("/api/v1/merchants/{$this->merchant->id}/dashboard")->assertOk();
    }
}
