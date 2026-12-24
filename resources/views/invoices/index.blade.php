@use('App\Support\Money')
<x-layout title="Invoices · {{ $merchant->name }}" :merchant="$merchant">
    <section class="panel">
        <h1>Invoices</h1>
        <table>
            <thead><tr><th>Number</th><th>Customer</th><th>Period</th><th class="num">Base</th><th class="num">Overage</th><th class="num">Total</th></tr></thead>
            <tbody>
            @forelse ($invoices as $invoice)
                <tr>
                    <td><a href="{{ route('invoices.show', $invoice) }}">{{ $invoice->displayNumber() }}</a></td>
                    <td>{{ $invoice->customer->name }}</td>
                    <td>{{ $invoice->period_start->format('j M Y') }} to {{ $invoice->period_end->subDay()->format('j M Y') }}</td>
                    <td class="num">{{ Money::display($invoice->base_minor, $invoice->currency) }}</td>
                    <td class="num">{{ Money::display($invoice->overage_minor, $invoice->currency) }}</td>
                    <td class="num">{{ Money::display($invoice->total_minor, $invoice->currency) }}</td>
                </tr>
            @empty
                <tr><td colspan="6">No invoices yet. They are issued after a billing cycle ends.</td></tr>
            @endforelse
            </tbody>
        </table>
        <p class="pages">
            @if ($invoices->previousPageUrl()) <a href="{{ $invoices->previousPageUrl() }}">Newer</a> @endif
            @if ($invoices->nextPageUrl()) <a href="{{ $invoices->nextPageUrl() }}">Older</a> @endif
        </p>
    </section>
</x-layout>
