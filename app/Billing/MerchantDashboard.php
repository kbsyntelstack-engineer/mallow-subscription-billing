<?php

namespace App\Billing;

use App\Billing\Data\DateRange;
use App\Enums\BillingCycleStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Customer;
use App\Models\Merchant;
use App\Support\Money;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The merchant dashboard, shared by the API and the web page.
 *
 * It reads daily_usages only, never the raw events, so its cost depends on the
 * number of customers and days and not on the number of events.
 */
final class MerchantDashboard
{
    public function __construct(
        private readonly BillingCache $cache,
        private readonly PlanCatalog $plans,
        private readonly ChargeCalculator $calculator,
    ) {}

    /** @return array<string, mixed> */
    public function for(Merchant $merchant): array
    {
        return $this->cache->remember(
            BillingCache::dashboard($merchant->id),
            'dashboard_ttl',
            fn () => $this->build($merchant),
        );
    }

    /** @return array<string, mixed> */
    private function build(Merchant $merchant): array
    {
        $today = $merchant->today();
        $top = $this->topCustomers($merchant, $today);
        $cycle = $this->currentCycles($merchant, $today, $top->pluck('customer_id')->all());

        return [
            'merchant' => ['id' => $merchant->id, 'name' => $merchant->name, 'currency' => $merchant->currency],
            'as_of' => now()->toIso8601String(),
            'current_cycle' => $cycle['summary'],
            'active_plans' => $cycle['plans'],
            // A customer has one running subscription at most, so nobody is counted twice.
            'subscribed_customers' => array_sum(array_column($cycle['plans'], 'subscribers')),
            'top_customers' => $top->map(fn (array $row) => [
                ...$row,
                'included_units' => $cycle['allowance_units'][$row['customer_id']] ?? null,
                'allowance_used_percent' => $cycle['allowance_percent'][$row['customer_id']] ?? null,
            ])->all(),
            'churn_risk' => $this->churnRisk($merchant, $today),
            'daily_usage' => $this->dailyUsage($merchant, $today),
        ];
    }

    /** @return Collection<int, array{customer_id: int, name: string, units: int}> */
    private function topCustomers(Merchant $merchant, CarbonImmutable $today): Collection
    {
        $rows = $this->usage($merchant, new DateRange($today->startOfMonth(), $today->addDay()))
            ->selectRaw('customer_id, SUM(units) AS total')
            ->groupBy('customer_id')
            ->orderByDesc('total')
            ->orderBy('customer_id')
            ->limit((int) config('billing.dashboard.top_customers'))
            ->get();

        $names = Customer::whereKey($rows->pluck('customer_id'))->pluck('name', 'id');

        return $rows->map(fn (object $row) => [
            'customer_id' => (int) $row->customer_id,
            'name' => $names[$row->customer_id],
            'units' => (int) $row->total,
        ]);
    }

    /**
     * Totals over every customer's current billing cycle.
     *
     * The projection extends the running segment at its average daily usage so
     * far and prices the result exactly like an invoice would.
     *
     * @param  list<int>  $customerIds  customers to report the allowance for
     * @return array{summary: array<string, mixed>, plans: list<array<string, mixed>>, allowance_units: array<int, int>, allowance_percent: array<int, float|null>}
     */
    private function currentCycles(Merchant $merchant, CarbonImmutable $today, array $customerIds): array
    {
        $segments = DB::table('billing_cycles as c')
            ->join('billing_cycle_segments as s', 's.billing_cycle_id', '=', 'c.id')
            ->leftJoin('daily_usages as d', fn (JoinClause $join) => $join
                ->on('d.customer_id', '=', 'c.customer_id')
                ->on('d.usage_date', '>=', 's.starts_on')
                ->on('d.usage_date', '<', 's.ends_on'))
            ->where('c.merchant_id', $merchant->id)
            ->where('c.status', BillingCycleStatus::Open->value)
            ->where('c.service_end', '>', $today->toDateString())
            ->where('c.service_start', '<=', $today->toDateString())
            ->groupBy('s.id', 's.plan_version_id', 's.starts_on', 's.ends_on', 'c.customer_id', 'c.cycle_start', 'c.cycle_end')
            ->selectRaw('s.plan_version_id, s.starts_on, s.ends_on, c.customer_id, c.cycle_start, c.cycle_end, COALESCE(SUM(d.units), 0) AS used')
            ->cursor();

        $used = $included = $accrued = $projected = 0;
        $plans = $pricings = $spans = $perCustomer = [];
        $tracked = array_flip($customerIds);

        foreach ($segments as $row) {
            $pricing = $pricings[$row->plan_version_id] ??= $this->plans->version((int) $row->plan_version_id);
            // Most customers share the same dates, so each combination is worked out once.
            [$days, $cycleDays, $elapsed] = $spans["{$row->starts_on}|{$row->ends_on}|{$row->cycle_start}|{$row->cycle_end}"]
                ??= $this->span($row, $today);

            $charge = $this->calculator->charge($pricing, $days, $cycleDays, (int) $row->used);
            $used += $charge->usedUnits;
            $included += $charge->includedUnits;
            $accrued += $charge->overageMinor;

            if (isset($tracked[$row->customer_id])) {
                $perCustomer[$row->customer_id]['used'] = ($perCustomer[$row->customer_id]['used'] ?? 0) + $charge->usedUnits;
                $perCustomer[$row->customer_id]['included'] = ($perCustomer[$row->customer_id]['included'] ?? 0) + $charge->includedUnits;
            }

            if ($elapsed > $days) {
                $projected += $charge->overageMinor; // A finished segment is final.

                continue;
            }

            $expected = BigInteger::of($charge->usedUnits)->multipliedBy($days)->dividedBy($elapsed, RoundingMode::HalfUp)->toInt();
            $projected += $this->calculator->charge($pricing, $days, $cycleDays, $expected)->overageMinor;

            $plans[$pricing->planId] ??= [
                'plan_id' => $pricing->planId,
                'name' => $pricing->planName,
                'billing_interval' => $pricing->interval->value,
                'subscribers' => 0,
            ];
            $plans[$pricing->planId]['subscribers']++;
        }

        usort($plans, fn (array $a, array $b) => [$b['subscribers'], $a['name']] <=> [$a['subscribers'], $b['name']]);

        return [
            'summary' => [
                'used_units' => $used,
                'included_units' => $included,
                'accrued_overage' => Money::fromMinor($accrued),
                'projected_overage_revenue' => Money::fromMinor($projected),
            ],
            'plans' => $plans,
            'allowance_units' => array_map(fn (array $c) => $c['included'], $perCustomer),
            'allowance_percent' => array_map(
                fn (array $c) => $c['included'] > 0 ? round($c['used'] / $c['included'] * 100, 1) : null,
                $perCustomer,
            ),
        ];
    }

    /** @return array{int, int, int} days in the segment, in the full cycle, and elapsed up to and including today */
    private function span(object $segment, CarbonImmutable $today): array
    {
        [$starts, $ends, $cycleStart, $cycleEnd] = array_map(
            fn (string $date) => CarbonImmutable::parse($date, 'UTC'),
            [$segment->starts_on, $segment->ends_on, $segment->cycle_start, $segment->cycle_end],
        );

        return [
            (new DateRange($starts, $ends))->days(),
            (new DateRange($cycleStart, $cycleEnd))->days(),
            (new DateRange($starts, $today->addDay()))->days(),
        ];
    }

    /**
     * Active customers whose usage fell by more than half month over month.
     *
     * Compares complete days only, and the same number of days in both months:
     * otherwise every customer would look like a churn risk early in the month.
     *
     * @return array<string, mixed>
     */
    private function churnRisk(Merchant $merchant, CarbonImmutable $today): array
    {
        $yesterday = $today->subDay();
        $current = new DateRange($yesterday->startOfMonth(), $today);
        $previousStart = $current->start->subMonth();

        // A finished month is compared with the whole month before it.
        $previousEnd = $yesterday->isLastOfMonth()
            ? $current->start
            : $previousStart->addDays($current->days())->min($current->start);
        $previous = new DateRange($previousStart, $previousEnd);

        $totals = $this->usage($merchant, new DateRange($previous->start, $current->end))
            ->where(fn (Builder $q) => $q
                ->where('usage_date', '<', $previous->end->toDateString())
                ->orWhere('usage_date', '>=', $current->start->toDateString()))
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(CASE WHEN usage_date < ? THEN units ELSE 0 END) AS previous_units', [$current->start->toDateString()])
            ->selectRaw('SUM(CASE WHEN usage_date >= ? THEN units ELSE 0 END) AS current_units', [$current->start->toDateString()]);

        $atRisk = DB::query()->fromSub($totals, 't')
            ->join('customers', 'customers.id', '=', 't.customer_id')
            ->join('subscriptions', 'subscriptions.active_customer_id', '=', 't.customer_id')
            ->where('subscriptions.status', SubscriptionStatus::Active->value)
            ->whereRaw('t.previous_units > 0 AND t.current_units * 100 < t.previous_units * ?', [100 - (int) config('billing.dashboard.churn_drop_percent')]);

        $customers = (clone $atRisk)
            ->orderByRaw('t.current_units * 1.0 / t.previous_units')
            ->orderByDesc('t.previous_units')
            ->limit((int) config('billing.dashboard.churn_list_limit'))
            ->get(['t.customer_id', 'customers.name', 't.previous_units', 't.current_units']);

        return [
            'compared' => [
                'current' => [$current->start->toDateString(), $current->end->subDay()->toDateString()],
                'previous' => [$previous->start->toDateString(), $previous->end->subDay()->toDateString()],
            ],
            'total' => $atRisk->count(),
            'customers' => $customers->map(fn (object $row) => [
                'customer_id' => (int) $row->customer_id,
                'name' => $row->name,
                'previous_units' => (int) $row->previous_units,
                'current_units' => (int) $row->current_units,
                'drop_percent' => round(100 - $row->current_units / $row->previous_units * 100, 1),
            ])->all(),
        ];
    }

    /** @return list<array{date: string, units: int}> */
    private function dailyUsage(Merchant $merchant, CarbonImmutable $today): array
    {
        $days = (int) config('billing.dashboard.trend_days');
        $start = $today->subDays($days - 1);

        $units = $this->usage($merchant, new DateRange($start, $today->addDay()))
            ->selectRaw('usage_date, SUM(units) AS total')
            ->groupBy('usage_date')
            ->pluck('total', 'usage_date');

        return array_map(function (int $offset) use ($start, $units) {
            $date = $start->addDays($offset)->toDateString();

            return ['date' => $date, 'units' => (int) ($units[$date] ?? 0)];
        }, range(0, $days - 1));
    }

    private function usage(Merchant $merchant, DateRange $days): Builder
    {
        return DB::table('daily_usages')
            ->where('merchant_id', $merchant->id)
            ->where('usage_date', '>=', $days->start->toDateString())
            ->where('usage_date', '<', $days->end->toDateString());
    }
}
