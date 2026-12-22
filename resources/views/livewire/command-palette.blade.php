<div x-data="commandPalette" x-on:keydown.escape.window="close()" class="no-print">
    <div x-show="open" x-cloak class="fixed inset-0 z-[55] flex items-start justify-center px-4 pt-[12vh]" role="dialog" aria-modal="true" aria-label="{{ __('ui.palette.label') }}">
        <div x-show="open" x-transition.opacity.duration.150ms class="absolute inset-0 bg-ink/40 backdrop-blur-[2px]" x-on:click="close()"></div>

        <div x-show="open" x-trap.noscroll="open"
            x-transition:enter="transition duration-150 ease-out" x-transition:enter-start="opacity-0 scale-[.98]" x-transition:enter-end="opacity-100 scale-100"
            class="relative w-full max-w-xl overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-black/5 dark:bg-[#132428] dark:ring-white/10">
            <div class="flex items-center gap-3 border-b border-slate-100 px-4 dark:border-white/8">
                <x-heroicon-o-magnifying-glass class="size-5 text-slate-400" aria-hidden="true" />
                <input x-ref="search" type="text" wire:model.live.debounce.200ms="query" placeholder="{{ __('ui.palette.placeholder') }}"
                    class="h-14 w-full border-0 bg-transparent text-base text-ink placeholder:text-slate-400 focus:ring-0 dark:text-white"
                    x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" x-on:keydown.enter.prevent="go()"
                    x-on:input="active = 0" role="combobox" aria-expanded="true" aria-autocomplete="list" autocomplete="off">
                <span wire:loading class="text-xs text-slate-400">…</span>
            </div>

            <div class="max-h-[50vh] overflow-y-auto p-2" role="listbox">
                @php $index = 0; @endphp
                @forelse ($groups as $group)
                    <p class="px-3 pt-2 pb-1 text-[0.7rem] font-semibold tracking-wider text-slate-400 uppercase">{{ $group['group'] }}</p>
                    @foreach ($group['items'] as $item)
                        <a href="{{ $item['url'] }}" wire:navigate data-palette-item role="option"
                            x-on:click="close()" x-on:mouseenter="active = {{ $index }}"
                            :aria-selected="active === {{ $index }}"
                            :class="active === {{ $index }} ? 'bg-primary-50 text-primary-800 dark:bg-primary-400/10 dark:text-primary-100' : 'text-ink dark:text-slate-200'"
                            class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm transition-colors duration-100">
                            <x-dynamic-component :component="'heroicon-o-'.$item['icon']" class="size-5 shrink-0 text-slate-400" aria-hidden="true" />
                            <span class="flex-1 truncate font-medium">{{ $item['label'] }}</span>
                            @if ($item['hint'])<span class="truncate text-xs text-slate-400">{{ $item['hint'] }}</span>@endif
                        </a>
                        @php $index++; @endphp
                    @endforeach
                @empty
                    <x-ui.empty-state :title="__('ui.palette.empty', ['query' => $query])" illustration="search" class="py-8" />
                @endforelse
            </div>

            <div class="flex items-center gap-4 border-t border-slate-100 bg-slate-50/70 px-4 py-2 text-xs text-slate-500 dark:border-white/8 dark:bg-white/2 dark:text-slate-400">
                <span><kbd class="font-sans font-semibold">↑↓</kbd> {{ __('ui.palette.hint_navigate') }}</span>
                <span><kbd class="font-sans font-semibold">↵</kbd> {{ __('ui.palette.hint_open') }}</span>
                <span><kbd class="font-sans font-semibold">Échap</kbd> {{ __('ui.palette.hint_close') }}</span>
            </div>
        </div>
    </div>
</div>
