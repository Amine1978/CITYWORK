@props(['label', 'description' => null, 'id' => null])

@php $id = $id ?? 'cb-'.\Illuminate\Support\Str::random(6); @endphp

<div class="flex items-start gap-3">
    <input type="checkbox" id="{{ $id }}" {{ $attributes->merge(['class' => 'mt-0.5 size-4.5 rounded-md border-slate-300 text-primary-600 focus:ring-primary-500/30 dark:border-white/20 dark:bg-white/5']) }} />
    <label for="{{ $id }}" class="text-sm">
        <span class="font-medium text-ink dark:text-slate-200">{{ $label }}</span>
        @if ($description)<span class="block text-ink-muted dark:text-slate-400">{{ $description }}</span>@endif
    </label>
</div>
