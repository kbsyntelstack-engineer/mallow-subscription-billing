@use('App\Support\Money')
<x-layout title="{{ $plan->name }} · {{ $merchant->name }}" :merchant="$merchant">
    <div class="columns">
        <form class="panel form" method="post" action="{{ route('plans.update', $plan) }}">
            @csrf
            @method('PATCH')
            <h1>{{ $plan->name }} @if ($plan->archived_at) <span class="tag">Archived</span> @endif</h1>
            <p class="note">Billed {{ $plan->billing_interval->value }}, {{ $plan->active_subscriptions_count }} active {{ Str::plural('subscriber', $plan->active_subscriptions_count) }}.</p>
            <x-field name="name" label="Name" maxlength="100" required :value="$plan->name"/>
            <x-plan-prices :currency="$merchant->currency" :version="$plan->versions->first()"/>
            <p class="note">New customers pay a new price at once. Current subscribers pay it from their next billing cycle.</p>
            <div class="actions"><button>Save changes</button> <a href="{{ route('plans.index') }}">Back to plans</a></div>
        </form>
        <aside>
            <section class="panel">
                <h2>Price history</h2>
                <ul>
                    @foreach ($plan->versions as $version)
                        <li>
                            <strong>{{ Money::display($version->base_price_minor, $merchant->currency) }}</strong> since {{ $version->effective_at->setTimezone($merchant->timezone)->format('j M Y') }}<br>
                            <small>{{ number_format($version->included_units) }} units, then {{ Money::rate($version->overage_rate_micros) }} each</small>
                        </li>
                    @endforeach
                </ul>
            </section>
            @unless ($plan->archived_at)
                <details class="panel danger">
                    <summary>Archive this plan</summary>
                    <p>It will take no new subscribers. Current ones keep it and keep being billed.</p>
                    <form method="post" action="{{ route('plans.destroy', $plan) }}">
                        @csrf
                        @method('DELETE')
                        <button class="destructive">Archive {{ $plan->name }}</button>
                    </form>
                </details>
            @endunless
        </aside>
    </div>
</x-layout>
