<?php

namespace Tests;

use App\Billing\ApiKeys;
use App\Billing\PlanCatalog;
use App\Billing\SubscriptionManager;
use App\Enums\BillingInterval;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class BillingTestCase extends TestCase
{
    use RefreshDatabase;

    protected Merchant $merchant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelToLocal('2026-04-01 12:00');
        $this->merchant = Merchant::factory()->create(['timezone' => 'Asia/Kolkata']);
    }

    /** Travel to a wall-clock time at the merchant (Asia/Kolkata, UTC+05:30). */
    protected function travelToLocal(string $time): void
    {
        $this->travelTo(now()->parse($time, 'Asia/Kolkata')->utc());
    }

    protected function plan(
        string $name = 'Growth',
        string $price = '3000.00',
        int $included = 3000,
        string $rate = '0.50',
        BillingInterval $interval = BillingInterval::Monthly,
        ?Merchant $merchant = null,
    ): Plan {
        return app(PlanCatalog::class)->create(
            $merchant ?? $this->merchant, $name, $interval, Money::toMinor($price), $included, Money::toMicros($rate),
        );
    }

    protected function subscriber(Plan $plan, string $name = 'Customer'): Customer
    {
        $customer = Customer::factory()->for($plan->merchant)->create(['name' => $name]);
        app(SubscriptionManager::class)->subscribe($customer, $plan);

        return $customer;
    }

    protected function subscriptionOf(Customer $customer): Subscription
    {
        return $customer->subscriptions()->latest('id')->firstOrFail();
    }

    /** Store a raw event directly, at noon local time on the given day. */
    protected function usage(Customer $customer, string $day, int $units): void
    {
        DB::table('usage_events')->insert([
            'merchant_id' => $customer->merchant_id,
            'customer_id' => $customer->id,
            'idempotency_key' => (string) Str::uuid(),
            'units' => $units,
            'usage_date' => $day,
            'occurred_at' => "{$day} 06:30:00",
            'created_at' => now(),
        ]);
    }

    protected function apiKey(?Merchant $merchant = null): string
    {
        return app(ApiKeys::class)->issue($merchant ?? $this->merchant, 'test');
    }

    /** How many database queries a piece of code runs. */
    protected function queriesDuring(callable $code): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $code();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
