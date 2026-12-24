@use('App\Support\Money')
<x-layout title="Plans · {{ $merchant->name }}" :merchant="$merchant">
    <section class="panel">
        <div class="heading">
            <h1>Plans</h1>
            <a class="button" href="{{ route('plans.create') }}">New plan</a>
        </div>
        <table>
            <thead><tr><th>Plan</th><th>Billed</th><th class="num">Base price</th><th class="num">Included units</th><th class="num">Per extra unit</th><th class="num">Subscribers</th></tr></thead>
            <tbody>
            @forelse ($plans as $plan)
                <tr>
                    <td><a href="{{ route('plans.edit', $plan) }}">{{ $plan->name }}</a> @if ($plan->archived_at) <span class="tag">Archived</span> @endif</td>
                    <td>{{ $plan->billing_interval->value }}</td>
                    <td class="num">{{ Money::display($plan->currentVersion->base_price_minor, $merchant->currency) }}</td>
                    <td class="num">{{ number_format($plan->currentVersion->included_units) }}</td>
                    <td class="num">{{ Money::rate($plan->currentVersion->overage_rate_micros) }}</td>
                    <td class="num">{{ number_format($plan->active_subscriptions_count) }}</td>
                </tr>
            @empty
                <tr><td colspan="6">No plans yet. Create one, so that customers can subscribe.</td></tr>
            @endforelse
            </tbody>
        </table>
        <x-pages :of="$plans"/>
    </section>
</x-layout>
