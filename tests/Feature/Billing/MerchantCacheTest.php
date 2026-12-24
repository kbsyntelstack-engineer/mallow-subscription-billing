<?php

namespace Tests\Feature\Billing;

use App\Billing\ApiKeys;
use App\Billing\MerchantSettings;
use Tests\BillingTestCase;

class MerchantCacheTest extends BillingTestCase
{
    public function test_a_miss_reads_the_database_and_a_hit_does_not(): void
    {
        $key = $this->apiKey();
        $authenticate = fn () => app(ApiKeys::class)->authenticate($key);

        $this->assertGreaterThan(0, $this->queriesDuring($authenticate));
        $this->assertSame(0, $this->queriesDuring($authenticate));
        $this->assertTrue($authenticate()['merchant']->is($this->merchant));
    }

    public function test_saving_the_model_directly_clears_the_cache(): void
    {
        $settings = app(MerchantSettings::class);
        $this->assertSame(120, $settings->merchant($this->merchant->id)->usage_rate_limit);

        $this->merchant->update(['usage_rate_limit' => 500]);

        $this->assertSame(500, $settings->merchant($this->merchant->id)->usage_rate_limit);
    }

    public function test_deleting_clears_the_cache(): void
    {
        $settings = app(MerchantSettings::class);
        $settings->merchant($this->merchant->id);

        $this->merchant->delete();

        $this->assertNull($settings->merchant($this->merchant->id));
    }

    public function test_renaming_a_plan_or_merchant_refreshes_the_dashboard(): void
    {
        $plan = $this->plan();
        $this->subscriber($plan);
        $dashboard = fn () => $this->withToken($this->apiKey())->getJson("/api/v1/merchants/{$this->merchant->id}/dashboard");
        $dashboard()->assertJsonPath('data.active_plans.0.name', 'Growth');

        $plan->update(['name' => 'Growth Plus']);
        $this->merchant->update(['name' => 'Renamed Ltd']);

        $dashboard()->assertJsonPath('data.active_plans.0.name', 'Growth Plus')->assertJsonPath('data.merchant.name', 'Renamed Ltd');
    }
}
