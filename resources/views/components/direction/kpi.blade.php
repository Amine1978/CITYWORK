{{-- Indicateur de direction : valeur, évolution (%) avec sa référence, précision libre. --}}
@props(['label', 'value', 'evolution' => null, 'reference' => null, 'hint' => null, 'tone' => null])

<div {{ $attributes->merge(['class' => 'card flex flex-col gap-2 p-5']) }}>
    <span class="text-sm font-medium text-ink-muted dark:text-slate-400">{{ $label }}</span>
    <span class="font-display text-2xl leading-tight font-bold {{ $tone === 'danger' ? 'text-red-700 dark:text-red-300' : 'text-ink dark:text-white' }}">{{ $value }}</span>
    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-ink-muted dark:text-slate-400">
        @if ($evolution !== null)
            <x-ui.badge :color="$evolution > 0 ? 'success' : ($evolution < 0 ? 'danger' : 'neutral')" :icon="$evolution > 0 ? 'arrow-trending-up' : ($evolution < 0 ? 'arrow-trending-down' : null)">{{ ($evolution > 0 ? '+' : '').str_replace('.', ',', (string) $evolution) }} %</x-ui.badge>
        @endif
        @if ($reference)<span>{{ $reference }}</span>@endif
        @if ($hint)<span>{{ $hint }}</span>@endif
    </div>
</div>
