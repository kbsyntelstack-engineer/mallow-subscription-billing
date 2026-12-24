<?php

namespace Tests\Feature\Billing;

use App\Billing\MerchantSettings;
use App\Models\Invoice;
use App\Models\Merchant;
use Illuminate\Support\Facades\DB;
use Tests\BillingTestCase;

class MerchantSettingsTest extends BillingTestCase
{
    public function test_a_new_merchant_gets_the_same_defaults_from_the_model_and_the_database(): void
    {
        $id = DB::table('merchants')->insertGetId(['name' => 'Plain', 'currency' => 'INR', 'timezone' => 'UTC']);
        $settings = ['usage_rate_limit', 'api_rate_limit', 'late_arrival_hours'];

        $this->assertSame((new Merchant)->only($settings), Merchant::findOrFail($id)->only($settings));
    }

    public function test_the_command_changes_only_what_is_given(): void
    {
        $this->artisan('merchant:configure', ['merchant' => $this->merchant->id, '--usage-rate-limit' => '6000'])->assertSuccessful();

        $merchant = $this->merchant->fresh();
        $this->assertSame([6000, 300, 24], [$merchant->usage_rate_limit, $merchant->api_rate_limit, $merchant->late_arrival_hours]);
    }

    public function test_the_command_rejects_impossible_values(): void
    {
        $this->artisan('merchant:configure', ['merchant' => $this->merchant->id, '--usage-rate-limit' => '0'])->assertExitCode(2);
        $this->artisan('merchant:configure', ['merchant' => $this->merchant->id, '--late-arrival-hours' => 'soon'])->assertExitCode(2);
        $this->artisan('merchant:configure', ['merchant' => 999])->assertFailed();

        $this->assertSame(120, $this->merchant->fresh()->usage_rate_limit);
    }

    public function test_each_merchant_has_its_own_rate_limits_and_changes_apply_at_once(): void
    {
        $other = Merchant::factory()->create();
        [$key, $otherKey] = [$this->apiKey(), $this->apiKey($other)];
        $limit = fn (string $key, string $method, string $uri) => $this->withToken($key)->json($method, "/api/v1/{$uri}")
            ->headers->get('X-RateLimit-Limit');

        $this->assertSame('120', $limit($key, 'POST', 'usage')); // also fills the key cache

        app(MerchantSettings::class)->update($this->merchant, ['usage_rate_limit' => 6000, 'api_rate_limit' => 900]);

        $this->assertSame(['6000', '900'], [$limit($key, 'POST', 'usage'), $limit($key, 'GET', 'plans')]);
        $this->assertSame(['120', '300'], [$limit($otherKey, 'POST', 'usage'), $limit($otherKey, 'GET', 'plans')]);
    }

    public function test_each_merchant_is_invoiced_after_its_own_late_window(): void
    {
        $patient = Merchant::factory()->create(['late_arrival_hours' => 72]);
        $this->subscriber($this->plan());
        $this->subscriber($this->plan(merchant: $patient));

        $this->travelToLocal('2026-05-02 00:05');
        $this->artisan('billing:run', ['--now' => true]);
        $this->assertSame([$this->merchant->id], Invoice::pluck('merchant_id')->all());

        $this->travelToLocal('2026-05-04 00:04');
        $this->artisan('billing:run', ['--now' => true]);
        $this->assertSame(1, Invoice::count());

        $this->travelToLocal('2026-05-04 00:05');
        $this->artisan('billing:run', ['--now' => true]);
        $this->assertSame(1, $patient->invoices()->count());
    }

    public function test_the_late_window_decides_which_events_are_accepted_and_aggregated(): void
    {
        app(MerchantSettings::class)->update($this->merchant, ['late_arrival_hours' => 72]);
        $customer = $this->subscriber($this->plan());

        $this->travelToLocal('2026-04-04 11:00');
        $this->record($customer->id, 'a', '2026-04-01T11:30:00+05:30')->assertCreated();
        $this->record($customer->id, 'b', '2026-04-01T10:30:00+05:30')->assertUnprocessable()->assertJsonPath('code', 'event_too_old');

        $this->artisan('usage:aggregate', ['--now' => true]);
        $this->assertDatabaseHas('daily_usages', ['customer_id' => $customer->id, 'usage_date' => '2026-04-01', 'units' => 10]);
    }

    public function test_extending_the_window_does_not_let_usage_into_an_invoiced_cycle(): void
    {
        $customer = $this->subscriber($this->plan());
        $this->travelToLocal('2026-05-02 09:00');
        $this->artisan('billing:run', ['--now' => true]);

        app(MerchantSettings::class)->update($this->merchant, ['late_arrival_hours' => 72]);

        // Accepting this would mean never billing it.
        $this->record($customer->id, 'april', '2026-04-30T23:00:00+05:30')
            ->assertUnprocessable()->assertJsonPath('code', 'already_invoiced');
        // Another merchant must not learn that this customer exists.
        $this->record($customer->id, 'x', '2026-04-30T23:00:00+05:30', Merchant::factory()->create(['late_arrival_hours' => 72]))
            ->assertNotFound()->assertJsonPath('code', 'unknown_customer');
        $this->record($customer->id, 'may', '2026-05-01T00:30:00+05:30')->assertCreated();
    }

    private function record(int $customerId, string $key, string $occurredAt, ?Merchant $merchant = null)
    {
        return $this->withToken($this->apiKey($merchant))->postJson(
            '/api/v1/usage',
            ['customer_id' => $customerId, 'units' => 10, 'occurred_at' => $occurredAt],
            ['Idempotency-Key' => $key],
        );
    }
}
