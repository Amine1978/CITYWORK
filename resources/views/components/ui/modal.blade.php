{{-- Fenêtre modale centrée. Usage : <x-ui.modal wire:model="confirming" title="…"> --}}
@props(['title' => '', 'description' => null, 'icon' => null, 'tone' => 'primary', 'width' => 'max-w-md'])

@php
    $tones = [
        'primary' => 'bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300',
        'danger' => 'bg-red-50 text-red-600 dark:bg-red-400/10 dark:text-red-300',
        'warning' => 'bg-amber-50 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300',
    ];
@endphp

<div x-data="{ open: @entangle($attributes->wire('model')) }" x-cloak x-on:keydown.escape.window="open = false">
    <template x-teleport="body">
        <div x-show="open" class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="{{ $id = 'modal-'.\Illuminate\Support\Str::random(6) }}">
            <div x-show="open" x-transition.opacity.duration.200ms class="absolute inset-0 bg-ink/45 backdrop-blur-[2px]" x-on:click="open = false"></div>
            <div x-show="open" x-trap.noscroll="open"
                x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 translate-y-3 scale-[.98]" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                class="relative w-full {{ $width }} rounded-2xl bg-white p-6 shadow-2xl dark:bg-[#132428]">
                <div class="flex gap-4">
                    @if ($icon)
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-full {{ $tones[$tone] ?? $tones['primary'] }}">
                            <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-6" aria-hidden="true" />
                        </span>
                    @endif
                    <div class="min-w-0 flex-1">
                        <h2 id="{{ $id }}" class="text-lg font-semibold text-ink dark:text-white">{{ $title }}</h2>
                        @if ($description)<p class="mt-1 text-sm text-ink-muted dark:text-slate-400">{{ $description }}</p>@endif
                        <div class="mt-3">{{ $slot }}</div>
                    </div>
                </div>
                @isset($footer)
                    <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">{{ $footer }}</div>
                @endisset
            </div>
        </div>
    </template>
</div>
