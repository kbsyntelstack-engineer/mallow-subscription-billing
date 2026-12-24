@use('App\Support\Money')
@php($money = fn (int $minor) => Money::display($minor, $merchant->currency))
<x-layout title="{{ $customer->name }} · {{ $merchant->name }}" :merchant="$merchant">
    <div class="columns">
        <div>
            <section class="panel">
                <h1>{{ $customer->name }}</h1>
                <p class="note">{{ $customer->external_id }} @if ($customer->email) · {{ $customer->email }} @endif</p>
                @if ($subscription)
                    <p><strong>{{ $subscription->plan->name }}</strong>, subscribed since {{ $subscription->started_on->format('j M Y') }}</p>
                @else
                    <p>No active subscription.</p>
                @endif
            </section>

            @if ($subscription)
                <section class="panel">
                    <h2>Current cycle, {{ $cycle->service_start->format('j M') }} to {{ $cycle->service_end->subDay()->format('j M Y') }}</h2>
                    @foreach ($segments as $part)
                        <div class="segment">
                            <p><strong>{{ $part->pricing->planName }}</strong>, {{ $part->segment->starts_on->format('j M') }} to {{ $part->segment->ends_on->subDay()->format('j M') }} ({{ $part->segment->days() }} of {{ $cycle->cycleDays() }} days)</p>
                            <progress max="{{ max(1, $part->charge->includedUnits) }}" value="{{ min($part->charge->usedUnits, max(1, $part->charge->includedUnits)) }}" @class(['over' => $part->charge->overageUnits > 0])></progress>
                            <p class="note">
                                {{ number_format($part->charge->usedUnits) }} of {{ number_format($part->charge->includedUnits) }} included units used.
                                Base {{ $money($part->charge->baseMinor) }}, overage so far {{ $money($part->charge->overageMinor) }}.
                            </p>
                        </div>
                    @endforeach
                </section>
            @endif

            <section class="panel">
                <h2>Invoices</h2>
                <table>
                    <tbody>
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td><a href="{{ route('invoices.show', $invoice) }}">{{ $invoice->displayNumber() }}</a></td>
                            <td>{{ $invoice->period_start->format('j M') }} to {{ $invoice->period_end->subDay()->format('j M Y') }}</td>
                            <td class="num">{{ Money::display($invoice->total_minor, $invoice->currency) }}</td>
                        </tr>
                    @empty
                        <tr><td>None yet. The first one is issued after the billing cycle ends.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </section>
        </div>
        <aside>
            <form class="panel" method="post" action="{{ $subscription ? route('customers.subscription.update', $customer) : route('customers.subscription.store', $customer) }}">
                @csrf
                @if ($subscription) @method('PUT') @endif
                <h2>{{ $subscription ? 'Change plan' : 'Start a subscription' }}</h2>
                @forelse ($plans as $plan)
                    <label class="choice">
                        <input type="radio" name="plan_id" value="{{ $plan->id }}" required>
                        <span>
                            <strong>{{ $plan->name }}</strong> {{ $money($plan->currentVersion->base_price_minor) }} {{ $plan->billing_interval->value }}<br>
                            <small>{{ number_format($plan->currentVersion->included_units) }} units, then {{ Money::rate($plan->currentVersion->overage_rate_micros) }} each</small>
                        </span>
                    </label>
                @empty
                    <p class="note">No {{ $subscription ? 'other ' : '' }}plan is available. <a href="{{ route('plans.create') }}">Create one</a>.</p>
                @endforelse
                @error('plan_id') <p class="error">{{ $message }}</p> @enderror
                @if ($plans->isNotEmpty())
                    <p class="note">Takes effect today. The current cycle is prorated by day.</p>
                    <button>{{ $subscription ? 'Change plan' : 'Subscribe' }}</button>
                @endif
            </form>
            @if ($subscription)
                <details class="panel danger">
                    <summary>Cancel the subscription</summary>
                    <p>It ends at the end of today. The days used are invoiced.</p>
                    <form method="post" action="{{ route('customers.subscription.destroy', $customer) }}">
                        @csrf
                        @method('DELETE')
                        <button class="destructive">Cancel subscription</button>
                    </form>
                </details>
            @endif
        </aside>
    </div>
</x-layout>
