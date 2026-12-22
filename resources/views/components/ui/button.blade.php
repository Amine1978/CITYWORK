@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'icon' => null,
    'iconRight' => null,
    'type' => 'button',
    'loading' => null,
])

@php
    $base = 'inline-flex items-center justify-center gap-2 font-semibold whitespace-nowrap rounded-xl transition duration-150 ease-out active:scale-[.98] disabled:opacity-50 disabled:pointer-events-none focus-visible:outline-2 focus-visible:outline-offset-2';

    $variants = [
        'primary' => 'bg-primary-600 text-white shadow-sm hover:bg-primary-700 focus-visible:outline-primary-600 dark:bg-primary-500 dark:hover:bg-primary-400 dark:text-primary-950',
        'secondary' => 'bg-white text-ink ring-1 ring-inset ring-slate-300 shadow-xs hover:bg-slate-50 dark:bg-white/5 dark:text-slate-100 dark:ring-white/15 dark:hover:bg-white/10',
        'soft' => 'bg-primary-50 text-primary-700 hover:bg-primary-100 dark:bg-primary-400/10 dark:text-primary-200 dark:hover:bg-primary-400/20',
        'ghost' => 'text-ink-muted hover:bg-slate-100 hover:text-ink dark:text-slate-300 dark:hover:bg-white/8 dark:hover:text-white',
        'accent' => 'bg-accent-400 text-ink shadow-sm hover:bg-accent-300 focus-visible:outline-accent-500',
        'danger' => 'bg-red-600 text-white shadow-sm hover:bg-red-700 focus-visible:outline-red-600',
        'danger-soft' => 'bg-red-50 text-red-700 hover:bg-red-100 dark:bg-red-500/10 dark:text-red-300 dark:hover:bg-red-500/20',
    ];

    $sizes = [
        'xs' => 'px-2 py-1 text-xs',
        'sm' => 'px-3 py-1.5 text-sm',
        'md' => 'px-4 py-2 text-sm',
        'lg' => 'px-5 py-2.5 text-base',
        'icon' => 'p-2 text-sm',
    ];

    $classes = $base.' '.($variants[$variant] ?? $variants['primary']).' '.($sizes[$size] ?? $sizes['md']);
    $iconClass = $size === 'xs' ? 'size-3.5' : 'size-4.5';
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon) <x-dynamic-component :component="'heroicon-o-'.$icon" class="{{ $iconClass }} shrink-0" aria-hidden="true" /> @endif
        {{ $slot }}
        @if ($iconRight) <x-dynamic-component :component="'heroicon-o-'.$iconRight" class="{{ $iconClass }} shrink-0" aria-hidden="true" /> @endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}
        @if ($loading) wire:loading.attr="disabled" wire:target="{{ $loading }}" @endif>
        @if ($loading)
            <svg wire:loading wire:target="{{ $loading }}" class="{{ $iconClass }} animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-opacity=".25" stroke-width="4"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></svg>
        @endif
        @if ($icon)
            @if ($loading)
                <span wire:loading.remove wire:target="{{ $loading }}" class="contents"><x-dynamic-component :component="'heroicon-o-'.$icon" class="{{ $iconClass }} shrink-0" aria-hidden="true" /></span>
            @else
                <x-dynamic-component :component="'heroicon-o-'.$icon" class="{{ $iconClass }} shrink-0" aria-hidden="true" />
            @endif
        @endif
        {{ $slot }}
        @if ($iconRight) <x-dynamic-component :component="'heroicon-o-'.$iconRight" class="{{ $iconClass }} shrink-0" aria-hidden="true" /> @endif
    </button>
@endif
