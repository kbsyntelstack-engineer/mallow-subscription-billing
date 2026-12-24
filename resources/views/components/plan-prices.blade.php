@props(['version' => null, 'currency'])
@use('App\Support\Money')
<x-field name="base_price" label="Base price per cycle ({{ $currency }})" placeholder="4999.00" inputmode="decimal" required
    :value="$version ? Money::fromMinor($version->base_price_minor) : null"/>
<x-field name="included_units" label="Included units per cycle" type="number" min="0" placeholder="40000" required
    :value="$version?->included_units"/>
<x-field name="overage_rate" label="Price per extra unit ({{ $currency }})" placeholder="0.08" inputmode="decimal" required
    hint="Up to 6 decimals." :value="$version ? Money::rate($version->overage_rate_micros) : null"/>
