@props(['href' => null, 'icon' => null, 'tone' => 'default'])

@php
    $classes = 'flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm transition duration-150 '.
        ($tone === 'danger'
            ? 'text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-400/10'
            : 'text-ink hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-white/8');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-dynamic-component :component="'heroicon-o-'.$icon" class="size-4.5 text-slate-400" aria-hidden="true" />@endif
        {{ $slot }}
    </a>
@else
    <button type="button" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-dynamic-component :component="'heroicon-o-'.$icon" class="size-4.5 text-slate-400" aria-hidden="true" />@endif
        {{ $slot }}
    </button>
@endif
