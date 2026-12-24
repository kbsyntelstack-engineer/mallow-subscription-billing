<?php

namespace Database\Seeders;

use App\Billing\PlanCatalog;
use App\Billing\SubscriptionManager;
use App\Enums\BillingInterval;
use App\Models\Customer;
use App\Models\Merchant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 50 lakh (5 million) usage events for one merchant: 10,000 customers, 50 days,
 * 10 events a day. MySQL only, takes several minutes, never runs by default:
 *
 *     php artisan db:seed --class=LoadTestSeeder
 */
class LoadTestSeeder extends Seeder
{
    private const int CUSTOMERS = 10_000;

    private const int DAYS = 50;

    public function run(PlanCatalog $plans, SubscriptionManager $subscriptions): void
    {
        if (app()->isProduction() || DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('The load test data is for a non-production MySQL database.');
        }

        $merchant = Merchant::create(['name' => 'Load Test', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata']);
        $today = $merchant->today();
        $first = $today->subDays(self::DAYS - 1);
        $plan = $plans->create($merchant, 'Load', BillingInterval::Monthly, 100_000, 25_000, 50_000);

        foreach (array_chunk(range(1, self::CUSTOMERS), 1000) as $numbers) {
            Customer::insert(array_map(fn (int $n) => [
                'merchant_id' => $merchant->id,
                'external_id' => "load-{$n}",
                'name' => "Load customer {$n}",
                'created_at' => now(),
                'updated_at' => now(),
            ], $numbers));
        }

        Date::setTestNow($merchant->startOfDay($first));
        $merchant->customers()->with('merchant')->eachById(fn (Customer $customer) => $subscriptions->subscribe($customer, $plan));
        Date::setTestNow();

        for ($day = $first; $day->lessThanOrEqualTo($today); $day = $day->addDay()) {
            $this->insertDay($merchant, $day);
            $this->command?->info("Events for {$day->toDateString()}");
        }
    }

    private function insertDay(Merchant $merchant, CarbonImmutable $day): void
    {
        // Hashed keys arrive in random order, the worst case for the unique index.
        DB::insert(
            'INSERT INTO usage_events (merchant_id, customer_id, idempotency_key, units, usage_date, occurred_at, created_at)
             WITH RECURSIVE n AS (SELECT 1 AS i UNION ALL SELECT i + 1 FROM n WHERE i < 10)
             SELECT c.merchant_id, c.id, MD5(CONCAT(c.id, ?, n.i)), 1 + FLOOR(RAND() * 199), ?, ?, NOW()
             FROM customers c CROSS JOIN n WHERE c.merchant_id = ?',
            [$day->toDateString(), $day->toDateString(), $merchant->startOfDay($day)->toDateTimeString(), $merchant->id],
        );
    }
}
