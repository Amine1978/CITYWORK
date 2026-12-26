{{-- Tuile KPI avec mini-courbe optionnelle (série de nombres). --}}
@props(['label', 'value', 'icon' => null, 'hint' => null, 'trend' => [], 'tone' => 'primary', 'href' => null])

@php
    $tones = [
        'primary' => ['bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300', 'var(--color-primary-600)'],
        'night' => ['bg-night-50 text-night-700 dark:bg-night-400/15 dark:text-night-200', 'var(--color-night-700)'],
        'amber' => ['bg-amber-50 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300', 'var(--color-amber-500)'],
        'danger' => ['bg-red-50 text-red-700 dark:bg-red-400/10 dark:text-red-300', '#dc2626'],
        'success' => ['bg-emerald-50 text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300', '#059669'],
    ];
    [$chip, $stroke] = $tones[$tone] ?? $tones['primary'];

    $points = '';
    $trend = array_values($trend);
    if (count($trend) > 1) {
        $min = min($trend); $max = max($trend); $span = max($max - $min, 1); $n = count($trend) - 1;
        $points = collect($trend)->map(fn ($v, $i) => round($i * 100 / $n, 2).','.round(28 - (($v - $min) / $span) * 24, 2))->implode(' ');
    }
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'card group flex flex-col gap-3 p-5 transition duration-200 '.($href ? 'hover:-translate-y-0.5 hover:shadow-[var(--shadow-lift)]' : '')]) }}>
    <div class="flex items-center justify-between gap-3">
        <span class="text-sm font-medium text-ink-muted dark:text-slate-400">{{ $label }}</span>
        @if ($icon)
            <span class="flex size-9 items-center justify-center rounded-xl {{ $chip }}">
                <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-5" aria-hidden="true" />
            </span>
        @endif
    </div>
    <div class="flex items-end justify-between gap-3">
        <span class="shrink-0 font-display text-[1.65rem] leading-none font-bold text-ink tabular dark:text-white">{{ $value }}</span>
        @if ($points)
            <svg viewBox="0 0 100 30" class="h-8 w-24 min-w-0 overflow-visible" preserveAspectRatio="none" aria-hidden="true">
                <polyline points="{{ $points }}" fill="none" style="stroke: {{ $stroke }}" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
            </svg>
        @endif
    </div>
    @if ($hint)<p class="text-xs text-ink-muted dark:text-slate-400">{{ $hint }}</p>@endif
</{{ $tag }}>
