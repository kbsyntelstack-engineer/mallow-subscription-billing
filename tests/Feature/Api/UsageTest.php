<?php

namespace Tests\Feature\Api;

use App\Billing\ApiKeys;
use App\Billing\MerchantSettings;
use App\Billing\SubscriptionManager;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\MerchantApiKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\BillingTestCase;

class UsageTest extends BillingTestCase
{
    private Customer $customer;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = $this->subscriber($this->plan());
        $this->key = $this->apiKey();
    }

    public function test_it_records_an_event(): void
    {
        $this->record('evt-1', ['units' => 25, 'occurred_at' => '2026-04-01T10:00:00+05:30'])
            ->assertCreated()
            ->assertJsonPath('data.units', 25)
            ->assertJsonPath('data.usage_date', '2026-04-01')
            ->assertJsonPath('data.occurred_at', '2026-04-01T04:30:00+00:00');

        $this->assertDatabaseCount('usage_events', 1);
    }

    public function test_a_retry_is_answered_with_the_original_event(): void
    {
        $id = $this->record('evt-1')->assertCreated()->json('data.id');

        $this->travel(30)->seconds();
        $this->record('evt-1')->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $id);

        $this->assertDatabaseCount('usage_events', 1);
    }

    public function test_a_retry_after_the_acceptance_window_is_still_a_success(): void
    {
        $event = ['occurred_at' => now()->toIso8601String()];
        $this->record('evt-1', $event)->assertCreated();

        $this->travel(3)->days();
        $this->record('evt-1', $event)->assertOk();
        $this->record('evt-2', $event)->assertUnprocessable()->assertJsonPath('code', 'event_too_old');
    }

    public function test_reusing_a_key_for_a_different_event_is_a_conflict(): void
    {
        $this->record('evt-1', ['units' => 10])->assertCreated();

        $this->record('evt-1', ['units' => 11])->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->record('evt-1', ['units' => 10, 'occurred_at' => now()->subHour()->toIso8601String()])->assertConflict();
        $this->assertDatabaseCount('usage_events', 1);
    }

    public function test_keys_are_case_sensitive(): void
    {
        $this->record('evt-a')->assertCreated();
        $this->record('evt-A')->assertCreated();
    }

    public function test_keys_of_different_merchants_do_not_collide(): void
    {
        $other = Merchant::factory()->create();
        $customer = $this->subscriber($this->plan(merchant: $other));

        $this->record('evt-1')->assertCreated();
        $this->record('evt-1', ['customer_id' => $customer->id], $this->apiKey($other))->assertCreated();
    }

    public function test_the_usage_date_is_the_merchants_calendar_day(): void
    {
        $this->travelToLocal('2026-04-03 01:00');

        // Midnight in India is 18:30 UTC on the day before.
        $this->record('evt-1', ['occurred_at' => '2026-04-02T18:29:59Z'])->assertJsonPath('data.usage_date', '2026-04-02');
        $this->record('evt-2', ['occurred_at' => '2026-04-02T18:30:00.250Z'])->assertJsonPath('data.usage_date', '2026-04-03');
    }

    public function test_it_rejects_events_it_could_not_bill(): void
    {
        $this->travelToLocal('2026-04-01 13:00');
        $this->record('a', ['occurred_at' => now()->addMinutes(6)->toIso8601String()])
            ->assertUnprocessable()->assertJsonPath('code', 'event_in_future');
        $this->record('b', ['occurred_at' => now()->subHours(20)->toIso8601String()])
            ->assertUnprocessable()->assertJsonPath('code', 'not_subscribed');

        $unsubscribed = Customer::factory()->for($this->merchant)->create();
        $this->record('c', ['customer_id' => $unsubscribed->id])->assertUnprocessable()->assertJsonPath('code', 'not_subscribed');

        $this->assertDatabaseCount('usage_events', 0);
    }

    public function test_a_new_subscription_is_effective_despite_the_cache(): void
    {
        $customer = Customer::factory()->for($this->merchant)->create();
        $this->record('a', ['customer_id' => $customer->id])->assertUnprocessable();

        app(SubscriptionManager::class)->subscribe($customer, $this->plan('Other'));

        $this->record('a', ['customer_id' => $customer->id])->assertCreated();
    }

    public function test_the_hot_path_is_a_single_insert(): void
    {
        $this->record('warm-up');

        DB::enableQueryLog();
        $this->record('evt-1')->assertCreated();

        $this->assertCount(1, DB::getQueryLog());
    }

    public function test_it_validates_the_payload(): void
    {
        $this->withToken($this->key)->postJson('/api/v1/usage', ['units' => 0, 'occurred_at' => '2026-04-01 10:00'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key', 'customer_id', 'units', 'occurred_at']);

        $this->record('bad key!')->assertJsonValidationErrors('idempotency_key');
        $this->record('evt', ['units' => 1.5])->assertJsonValidationErrors('units');
    }

    public function test_it_requires_a_valid_key(): void
    {
        $this->postJson('/api/v1/usage')->assertUnauthorized();
        $this->record('evt-1', key: 'mk_wrong')->assertUnauthorized();

        $this->record('evt-1')->assertCreated();
        app(ApiKeys::class)->revoke(MerchantApiKey::firstOrFail());
        $this->record('evt-2')->assertUnauthorized();
    }

    public function test_usage_and_the_other_endpoints_have_separate_limits(): void
    {
        app(MerchantSettings::class)->update($this->merchant, ['usage_rate_limit' => 1, 'api_rate_limit' => 1]);
        $plans = fn () => $this->withToken($this->key)->getJson('/api/v1/plans');

        $this->record('evt-1')->assertCreated();
        $this->record('evt-2')->assertTooManyRequests();

        $plans()->assertOk();
        $plans()->assertTooManyRequests();
    }

    public function test_customers_of_another_merchant_do_not_exist(): void
    {
        $this->record('evt-1', key: $this->apiKey(Merchant::factory()->create()))
            ->assertNotFound()->assertJsonPath('code', 'unknown_customer');
    }

    public function test_it_is_rate_limited_per_api_key(): void
    {
        app(MerchantSettings::class)->update($this->merchant, ['usage_rate_limit' => 2]);

        $this->record('evt-1')->assertCreated()->assertHeader('X-RateLimit-Limit', 2);
        $this->record('evt-2')->assertCreated();
        $this->record('evt-3')->assertTooManyRequests()->assertHeader('Retry-After');

        // Another key has a budget of its own, and the limit resets.
        $this->record('evt-3', key: $this->apiKey())->assertCreated();
        $this->travel(61)->seconds();
        $this->record('evt-4')->assertCreated();
    }

    /** @param array<string, mixed> $event */
    private function record(string $idempotencyKey, array $event = [], ?string $key = null): TestResponse
    {
        return $this->withToken($key ?? $this->key)->postJson(
            '/api/v1/usage',
            ['customer_id' => $this->customer->id, 'units' => 10, ...$event],
            ['Idempotency-Key' => $idempotencyKey],
        );
    }
}
