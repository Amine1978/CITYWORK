{{-- Enveloppe label + aide + erreur autour d'un contrôle. --}}
@props(['label' => null, 'for' => null, 'error' => null, 'hint' => null, 'required' => false])

@php $errorKey = $error ?? $for; @endphp

<div {{ $attributes->merge(['class' => 'space-y-1.5']) }}>
    @if ($label)
        <label for="{{ $for }}" class="block text-sm font-medium text-ink dark:text-slate-200">
            {{ $label }}@if ($required)<span class="text-red-600 dark:text-red-400" aria-hidden="true"> *</span>@endif
        </label>
    @endif
    {{ $slot }}
    @if ($hint)
        <p id="{{ $for }}-hint" class="text-xs text-ink-muted dark:text-slate-400">{{ $hint }}</p>
    @endif
    @if ($errorKey)
        @error($errorKey)
            <p id="{{ $for }}-error" class="flex items-center gap-1 text-xs font-medium text-red-700 dark:text-red-300" role="alert">
                <x-heroicon-m-exclamation-circle class="size-4 shrink-0" aria-hidden="true" />{{ $message }}
            </p>
        @enderror
    @endif
</div>
