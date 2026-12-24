@use('App\Support\Money')
@php
    $cycle = $dashboard['current_cycle'];
    $plans = $dashboard['active_plans'];
    $churn = $dashboard['churn_risk'];
    $money = fn (string $amount) => Money::display(Money::toMinor($amount), $merchant->currency);
@endphp
<x-layout title="Dashboard · {{ $merchant->name }}" :merchant="$merchant" :reload-after="session('refreshing') ? 3 : null">
    <div class="heading">
        <p class="note">Totals as of {{ \Carbon\CarbonImmutable::parse($dashboard['as_of'])->setTimezone($merchant->timezone)->format('j M Y, H:i:s') }}</p>
        @if (session('refreshing'))
            <p class="note" role="status">Adding up the latest usage…</p>
        @else
            <form method="post" action="{{ route('dashboard.refresh') }}">
                @csrf
                <button class="secondary">Update totals now</button>
            </form>
        @endif
    </div>
    <section class="cards">
        <article class="card usage">
            <h2>Current cycle usage</h2>
            <p class="figure">{{ number_format($cycle['used_units']) }} <small>/ {{ number_format($cycle['included_units']) }} units</small></p>
        </article>
        <article class="card revenue">
            <h2>Projected overage revenue</h2>
            <p class="figure">{{ $money($cycle['projected_overage_revenue']) }}</p>
            <p class="note">{{ $money($cycle['accrued_overage']) }} accrued so far</p>
        </article>
        <article class="card plans">
            <h2>Active plans</h2>
            @forelse ($plans as $plan)
                @if ($loop->first)
                    <p class="figure">{{ $plan['name'] }} <small>{{ $plan['billing_interval'] }}, {{ $plan['subscribers'] }} {{ Str::plural('subscriber', $plan['subscribers']) }}</small></p>
                @endif
            @empty
                <p class="figure">None</p>
            @endforelse
            @if (count($plans) > 1)
                <p class="note">Also {{ collect($plans)->skip(1)->map(fn ($p) => "{$p['name']} ({$p['subscribers']})")->join(', ') }}</p>
            @endif
        </article>
    </section>

    <div class="columns">
        <div>
            <section class="panel">
                <h2>Top {{ config('billing.dashboard.top_customers') }} customers by usage this month</h2>
                <p class="note">{{ number_format($dashboard['subscribed_customers']) }} subscribed {{ Str::plural('customer', $dashboard['subscribed_customers']) }}</p>
                <table>
                    <thead><tr><th>Customer</th><th class="num">Units</th><th class="num">Included units</th><th class="num">Allowance used this cycle</th></tr></thead>
                    <tbody>
                    @forelse ($dashboard['top_customers'] as $customer)
                        <tr>
                            <td><a href="{{ route('customers.show', $customer['customer_id']) }}">{{ $customer['name'] }}</a></td>
                            <td class="num">{{ number_format($customer['units']) }}</td>
                            <td class="num">{{ $customer['included_units'] === null ? 'n/a' : number_format($customer['included_units']) }}</td>
                            <td class="num">{{ $customer['allowance_used_percent'] === null ? 'n/a' : $customer['allowance_used_percent'].'%' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">No usage recorded this month.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </section>
            <section class="panel">
                <h2>Daily usage, last {{ count($dashboard['daily_usage']) }} days</h2>
                <x-usage-chart :days="$dashboard['daily_usage']" />
                <p class="note">The last point is today and still growing.</p>
            </section>
        </div>
        <aside>
            <section class="panel churn">
                <h2>Churn risk: usage down more than {{ config('billing.dashboard.churn_drop_percent') }}%</h2>
                <ul>
                    @forelse ($churn['customers'] as $customer)
                        <li><a href="{{ route('customers.show', $customer['customer_id']) }}">{{ $customer['name'] }}</a> <strong>{{ $customer['drop_percent'] }}% drop</strong></li>
                    @empty
                        <li>No customers at risk.</li>
                    @endforelse
                </ul>
                @if ($churn['total'] > count($churn['customers']))
                    <p class="note">Showing the {{ count($churn['customers']) }} largest drops of {{ $churn['total'] }}.</p>
                @endif
                <p class="note">
                    {{ implode(' to ', $churn['compared']['current']) }}<br>
                    against {{ implode(' to ', $churn['compared']['previous']) }}
                </p>
            </section>
            <section class="panel system">
                <h2>System status</h2>
                <ul>
                    <li>Plan pricing cache: {{ $system['cache'] }}, TTL {{ $system['pricing_ttl_hours'] }} h</li>
                    <li>Aggregation: queued every 10 min, {{ $system['customers_per_job'] }} customers per job</li>
                    <li>Usage endpoint: {{ $system['rate_limit'] }} requests/min per API key</li>
                </ul>
            </section>
        </aside>
    </div>
</x-layout>
