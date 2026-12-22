{{-- Tiroir latéral pour les formulaires rapides. Usage : <x-ui.drawer wire:model="open" title="…"> --}}
@props(['title' => '', 'description' => null, 'width' => 'max-w-lg'])

<div x-data="{ open: @entangle($attributes->wire('model')) }" x-cloak
    x-on:keydown.escape.window="open = false">
    <template x-teleport="body">
        <div x-show="open" class="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="{{ $id = 'drawer-'.\Illuminate\Support\Str::random(6) }}">
            <div x-show="open" x-transition.opacity.duration.200ms class="absolute inset-0 bg-ink/40 backdrop-blur-[2px]" x-on:click="open = false"></div>
            <div x-show="open"
                x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
                x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
                x-trap.noscroll="open"
                class="absolute inset-y-0 right-0 flex w-full {{ $width }} flex-col bg-white shadow-2xl dark:bg-[#132428]">
                <header class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-5 dark:border-white/8">
                    <div>
                        <h2 id="{{ $id }}" class="text-lg font-semibold text-ink dark:text-white">{{ $title }}</h2>
                        @if ($description)<p class="mt-0.5 text-sm text-ink-muted dark:text-slate-400">{{ $description }}</p>@endif
                    </div>
                    <x-ui.button variant="ghost" size="icon" icon="x-mark" x-on:click="open = false" :aria-label="__('ui.close')" />
                </header>
                <div class="flex-1 overflow-y-auto px-6 py-5">{{ $slot }}</div>
                @isset($footer)
                    <footer class="flex justify-end gap-2 border-t border-slate-100 bg-slate-50/70 px-6 py-4 dark:border-white/8 dark:bg-white/2">{{ $footer }}</footer>
                @endisset
            </div>
        </div>
    </template>
</div>
