{{-- État vide illustré. --}}
@props(['title', 'description' => null, 'illustration' => 'desk'])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center px-6 py-12 text-center']) }}>
    <x-ui.illustration :name="$illustration" class="mb-5 h-28 w-auto" />
    <h3 class="text-base font-semibold text-ink dark:text-white">{{ $title }}</h3>
    @if ($description)<p class="mt-1 max-w-sm text-sm text-ink-muted dark:text-slate-400">{{ $description }}</p>@endif
    @if (! $slot->isEmpty())<div class="mt-5 flex flex-wrap justify-center gap-2">{{ $slot }}</div>@endif
</div>
