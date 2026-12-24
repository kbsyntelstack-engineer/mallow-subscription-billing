@props(['days'])
@php
    [$width, $height, $left, $bottom, $top] = [720, 220, 64, 28, 12];
    $max = max(1, ...array_column($days, 'units'));
    $x = fn (int $i) => round($left + $i * ($width - $left - 8) / max(1, count($days) - 1), 1);
    $y = fn (float $units) => round($top + (1 - $units / $max) * ($height - $top - $bottom), 1);
    // Laravel's Number::abbreviate() would need the intl extension.
    $short = fn (float $units) => match (true) {
        $units >= 1_000_000 => round($units / 1_000_000, 1).'M',
        $units >= 1_000 => round($units / 1_000, 1).'K',
        default => (string) round($units),
    };
    $points = collect($days)->map(fn ($day, $i) => $x($i).','.$y($day['units']))->join(' ');
@endphp
<svg class="chart" viewBox="0 0 {{ $width }} {{ $height }}" role="img" aria-label="Units per day. The highest day had {{ number_format($max) }} units.">
    @foreach ([0, 0.5, 1] as $share)
        <line class="grid" x1="{{ $left }}" x2="{{ $width - 8 }}" y1="{{ $y($max * $share) }}" y2="{{ $y($max * $share) }}"/>
        <text x="{{ $left - 8 }}" y="{{ $y($max * $share) + 4 }}" text-anchor="end">{{ $short($max * $share) }}</text>
    @endforeach
    <polyline points="{{ $points }}"/>
    @foreach ($days as $i => $day)
        @php($date = \Carbon\CarbonImmutable::parse($day['date'])->format('j M'))
        <circle cx="{{ $x($i) }}" cy="{{ $y($day['units']) }}" r="7"><title>{{ $date }}: {{ number_format($day['units']) }} units</title></circle>
        @if ($i % 7 === 0)
            <text x="{{ $x($i) }}" y="{{ $height - 8 }}" text-anchor="{{ $i === 0 ? 'start' : 'middle' }}">{{ $date }}</text>
        @endif
    @endforeach
</svg>
