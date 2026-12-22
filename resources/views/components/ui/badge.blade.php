{{-- Statuts : success (payé, vide), warning (à payer, occupé), danger (retard), info, neutral, primary. --}}
@props(['color' => 'neutral', 'dot' => false, 'icon' => null])

@php
    $colors = [
        'success' => 'bg-emerald-50 text-emerald-800 ring-emerald-600/20 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-400/25',
        'warning' => 'bg-amber-50 text-amber-800 ring-amber-500/30 dark:bg-amber-400/10 dark:text-amber-200 dark:ring-amber-400/25',
        'danger' => 'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-400/10 dark:text-red-300 dark:ring-red-400/25',
        'info' => 'bg-night-50 text-night-700 ring-night-600/20 dark:bg-night-400/15 dark:text-night-200 dark:ring-night-300/25',
        'primary' => 'bg-primary-50 text-primary-800 ring-primary-600/20 dark:bg-primary-400/10 dark:text-primary-200 dark:ring-primary-300/25',
        'neutral' => 'bg-slate-100 text-slate-700 ring-slate-500/15 dark:bg-white/8 dark:text-slate-300 dark:ring-white/10',
    ];
    $dots = [
        'success' => 'bg-emerald-500', 'warning' => 'bg-amber-500', 'danger' => 'bg-red-500',
        'info' => 'bg-night-500', 'primary' => 'bg-primary-500', 'neutral' => 'bg-slate-400',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset '.($colors[$color] ?? $colors['neutral'])]) }}>
    @if ($dot)<span class="size-1.5 rounded-full {{ $dots[$color] ?? $dots['neutral'] }}" aria-hidden="true"></span>@endif
    @if ($icon)<x-dynamic-component :component="'heroicon-m-'.$icon" class="size-3.5" aria-hidden="true" />@endif
    {{ $slot }}
</span>
