<?php

namespace Database\Seeders;

use App\Billing\ApiKeys;
use App\Billing\PlanCatalog;
use App\Billing\SubscriptionManager;
use App\Enums\BillingInterval;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A demo tenant with about three months of history, produced by the real
 * services: subscriptions are made "in the past" and billing is then run.
 */
class DemoSeeder extends Seeder
{
    /** Public knowledge, so this seeder refuses to run in production. */
    public const string API_KEY = 'mk_demo_acme_local_only_do_not_use_in_production';

    public const string GLOBEX_API_KEY = 'mk_demo_globex_local_only_do_not_use_in_production';

    public function __construct(
        private readonly PlanCatalog $plans,
        private readonly SubscriptionManager $subscriptions,
        private readonly ApiKeys $keys,
    ) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must not be seeded in production.');
        }

        if (Merchant::where('name', 'Acme Corp')->exists()) {
            $this->command?->warn('Demo data is already present; nothing was changed.');

            return;
        }

        mt_srand(42);

        $acme = Merchant::create(['name' => 'Acme Corp', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata']);
        $this->keys->store($acme, 'Demo', self::API_KEY);
        User::create(['merchant_id' => $acme->id, 'name' => 'Acme Admin', 'email' => 'admin@acme.test', 'password' => 'password']);

        $start = $acme->today()->startOfMonth()->subMonths(2);

        [$starter, $growth, $scale] = $this->at($acme, $start, fn () => [
            $this->plans->create($acme, 'Starter', BillingInterval::Monthly, 99_900, 10_000, 120_000),
            $this->plans->create($acme, 'Growth', BillingInterval::Monthly, 499_900, 40_000, 80_000),
            $this->plans->create($acme, 'Scale', BillingInterval::Monthly, 1_499_900, 150_000, 50_000),
        ]);

        // name, email, plan, subscribed after n days, units per day, factor for the current month
        $customers = [
            ['Beta Retail Pvt Ltd', 'accounts@betaretail.test', $growth, 0, 1_900, 1.0],
            ['Craft Foods Co.', 'billing@craftfoods.test', $growth, 0, 1_450, 1.05],
            ['Delta Mart', 'accounts@deltamart.test', $growth, 0, 1_100, 1.0],
            ['Nova Traders', 'finance@novatraders.test', $growth, 0, 900, 0.38],
            ['QuickMart', 'billing@quickmart.test', $starter, 0, 400, 0.45],
            ['Evergreen Labs', 'accounts@evergreenlabs.test', $starter, 12, 380, 1.0],
            ['Falcon Logistics', 'finance@falconlogistics.test', $scale, 0, 4_600, 1.1],
            ['Gita Textiles', 'accounts@gitatextiles.test', $starter, 20, 290, 1.0],
            ['Harbor Analytics', 'billing@harboranalytics.test', $starter, 5, 520, 1.1],
        ];

        foreach ($customers as [$name, $email, $plan, $delay, $perDay, $factor]) {
            // The merchant's own id for the customer, in the form the sample product generates at sign-up.
            $customer = $acme->customers()->create(['external_id' => 'cus_'.bin2hex(random_bytes(4)), 'name' => $name, 'email' => $email]);
            $from = $start->addDays($delay);
            $this->at($acme, $from, fn () => $this->subscriptions->subscribe($customer, $plan));
            $this->usage($acme, $customer, $from, $perDay, $factor);
        }

        // An upgrade in the middle of last month, so there is an invoice with two segments.
        $this->upgrade($acme, 'Harbor Analytics', $growth, $start->addMonth()->addDays(14));

        // A second tenant, to demonstrate isolation. It has plans but no customers, so all
        // that its dashboard shows is what its own customers do from now on.
        $globex = Merchant::create(['name' => 'Globex', 'currency' => 'USD', 'timezone' => 'America/New_York']);
        User::create(['merchant_id' => $globex->id, 'name' => 'Globex Admin', 'email' => 'admin@globex.test', 'password' => 'password']);
        $this->keys->store($globex, 'Demo', self::GLOBEX_API_KEY);
        $this->plans->create($globex, 'Team', BillingInterval::Monthly, 4_900, 5_000, 20_000);
        $this->plans->create($globex, 'Business', BillingInterval::Monthly, 19_900, 25_000, 10_000);

        Artisan::call('usage:aggregate', ['--from' => $start->toDateString(), '--now' => true]);
        Artisan::call('billing:run', ['--now' => true]);

        $this->command?->info('Sign in as admin@acme.test or admin@globex.test / password');
        $this->command?->info('API keys: '.self::API_KEY.' and '.self::GLOBEX_API_KEY);
    }

    private function upgrade(Merchant $merchant, string $name, Plan $plan, CarbonImmutable $day): void
    {
        $subscription = $merchant->customers()->where('name', $name)->firstOrFail()->activeSubscription()->firstOrFail();

        $this->at($merchant, $day, fn () => $this->subscriptions->changePlan($subscription, $plan));
    }

    private function usage(Merchant $merchant, Customer $customer, CarbonImmutable $from, int $perDay, float $factor): void
    {
        $today = $merchant->today();
        $rows = [];

        for ($day = $from; $day->lessThanOrEqualTo($today); $day = $day->addDay()) {
            $target = $perDay * ($day->greaterThanOrEqualTo($today->startOfMonth()) ? $factor : 1.0);

            foreach ([9, 12, 15, 18] as $hour) {
                $occurredAt = $merchant->startOfDay($day)->addHours($hour)->addMinutes(mt_rand(0, 59));

                if ($occurredAt->isFuture()) {
                    continue;
                }

                $rows[] = [
                    'merchant_id' => $merchant->id,
                    'customer_id' => $customer->id,
                    'idempotency_key' => 'demo-'.Str::uuid(),
                    'units' => max(1, (int) round($target / 4 * mt_rand(85, 115) / 100)),
                    'usage_date' => $day->toDateString(),
                    'occurred_at' => $occurredAt->toDateTimeString(),
                    'created_at' => $occurredAt->toDateTimeString(),
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('usage_events')->insert($chunk);
        }
    }

    /**
     * Run something as if it were noon on a past day.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function at(Merchant $merchant, CarbonImmutable $day, callable $callback): mixed
    {
        Date::setTestNow($merchant->startOfDay($day)->addHours(12));

        try {
            return $callback();
        } finally {
            Date::setTestNow();
        }
    }
}
