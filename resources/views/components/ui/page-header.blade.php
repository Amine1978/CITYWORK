@props(['title', 'description' => null, 'icon' => null])

<div {{ $attributes->merge(['class' => 'mb-6 flex flex-wrap items-end justify-between gap-4']) }}>
    <div class="flex items-center gap-3">
        @if ($icon)
            <span class="hidden size-11 items-center justify-center rounded-2xl bg-primary-50 text-primary-700 sm:flex dark:bg-primary-400/10 dark:text-primary-300">
                <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-6" aria-hidden="true" />
            </span>
        @endif
        <div>
            <h1 class="text-2xl font-bold text-ink sm:text-[1.7rem] dark:text-white">{{ $title }}</h1>
            @if ($description)<p class="mt-0.5 text-sm text-ink-muted dark:text-slate-400">{{ $description }}</p>@endif
        </div>
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
