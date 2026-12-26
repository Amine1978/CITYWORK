{{--
    Graphique ApexCharts (chargé à la demande), avec un tableau de données lisible par les
    lecteurs d'écran. Usage : <x-ui.chart type="bar" :series="…" :categories="…" unit="money" label="…" />
    Les valeurs sont des nombres pour l'affichage uniquement (montants en dinars).
--}}
@props(['type' => 'bar', 'series' => [], 'categories' => [], 'labels' => [], 'unit' => null, 'colors' => null, 'height' => 280, 'label' => '', 'totalLabel' => null, 'empty' => null, 'stacked' => null])

@php
    $config = array_filter([
        'type' => $type, 'series' => $series, 'categories' => $categories, 'labels' => $labels, 'unit' => $unit,
        'colors' => $colors, 'height' => $height, 'totalLabel' => $totalLabel, 'stacked' => $stacked, 'empty' => $empty ?? __('dashboard.charts.empty'),
    ], fn ($v) => $v !== null);
    $fmt = fn ($v) => match ($unit) { 'money' => \App\Support\Money::ofMillimes((int) round($v * 1000))->format(), 'percent' => round($v).' %', default => $v };
@endphp

<figure {{ $attributes->merge(['class' => 'relative']) }} wire:ignore>
    <div x-data="chart(@js($config))" role="img" aria-label="{{ $label }}">
        <div x-ref="canvas" style="min-height: {{ $height }}px">
            <div class="flex h-full items-end gap-2 px-2 pt-6" style="height: {{ $height - 20 }}px" aria-hidden="true">
                @for ($i = 0; $i < 8; $i++)<div class="skeleton flex-1 rounded-md" style="height: {{ 30 + ($i * 37) % 60 }}%"></div>@endfor
            </div>
        </div>
    </div>
    <div class="sr-only">
    <table>
        <caption>{{ $label }}</caption>
        @if ($type === 'donut')
            @foreach ($labels as $i => $l)
                <tr><th scope="row">{{ $l }}</th><td>{{ $fmt($series[$i] ?? 0) }}</td></tr>
            @endforeach
        @else
            <tr><th scope="col"></th>@foreach ($series as $s)<th scope="col">{{ $s['name'] }}</th>@endforeach</tr>
            @foreach ($categories as $i => $c)
                <tr><th scope="row">{{ $c }}</th>@foreach ($series as $s)<td>{{ ($s['data'][$i] ?? null) === null ? '' : $fmt($s['data'][$i]) }}</td>@endforeach</tr>
            @endforeach
        @endif
    </table>
    </div>
</figure>
