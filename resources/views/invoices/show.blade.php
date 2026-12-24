@use('App\Support\Money')
@use('App\Enums\InvoiceLineType')
<x-layout title="{{ $invoice->displayNumber() }} · {{ $merchant->name }}" :merchant="$merchant">
    <section class="panel">
        <h1>{{ $invoice->displayNumber() }}</h1>
        <p>{{ $invoice->customer->name }}, {{ $invoice->period_start->format('j M Y') }} to {{ $invoice->period_end->subDay()->format('j M Y') }}</p>
        <table>
            <thead><tr><th>Item</th><th>Days</th><th>Calculation</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @foreach ($invoice->lines as $line)
                <tr>
                    <td>{{ $line->description }}</td>
                    <td>{{ $line->starts_on->format('j M') }} to {{ $line->ends_on->subDay()->format('j M') }}</td>
                    <td>
                        @if ($line->type === InvoiceLineType::Base)
                            {{ Money::display(intdiv($line->rate_micros, 10_000), $invoice->currency) }} × {{ $line->billed_days }}/{{ $line->cycle_days }} days
                        @else
                            {{ number_format($line->used_units) }} used, {{ number_format($line->included_units) }} included,
                            {{ number_format($line->overage_units) }} over at {{ rtrim(rtrim(Money::fromMicros($line->rate_micros), '0'), '.') }} each
                        @endif
                    </td>
                    <td class="num">{{ Money::display($line->amount_minor, $invoice->currency) }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><th colspan="3">Total</th><th class="num">{{ Money::display($invoice->total_minor, $invoice->currency) }}</th></tr></tfoot>
        </table>
    </section>
</x-layout>
