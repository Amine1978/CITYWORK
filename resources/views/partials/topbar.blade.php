@php $user = auth()->user(); @endphp

<header class="no-print sticky top-0 z-30 border-b border-slate-200/70 bg-canvas/85 backdrop-blur-md dark:border-white/6 dark:bg-[#0d1a1d]/85">
    <div class="mx-auto flex h-16 max-w-7xl items-center gap-3 px-4 sm:px-6 lg:px-8">
        <button type="button" class="shrink-0 rounded-lg p-2 text-ink-muted hover:bg-slate-200/60 lg:hidden dark:text-slate-300 dark:hover:bg-white/8" x-on:click="$store.sidebar.mobileOpen = true">
            <span class="sr-only">{{ __('ui.open_menu') }}</span><x-heroicon-o-bars-3 class="size-6" aria-hidden="true" />
        </button>

        {{-- Recherche globale : ouvre la palette de commandes --}}
        <button type="button" x-on:click="$dispatch('open-command-palette')"
            class="group flex h-10 w-full max-w-md min-w-0 items-center gap-3 rounded-xl border border-slate-200 bg-white px-3 text-left text-sm text-slate-400 shadow-xs transition duration-150 hover:border-primary-300 dark:border-white/10 dark:bg-white/4 dark:hover:border-primary-400/40">
            <x-heroicon-o-magnifying-glass class="size-4.5 shrink-0 text-slate-400 group-hover:text-primary-600" aria-hidden="true" />
            <span class="min-w-0 flex-1 truncate">{{ __('ui.search_placeholder') }}</span>
            <kbd class="hidden rounded-md border border-slate-200 bg-slate-50 px-1.5 py-0.5 font-sans text-[0.7rem] font-semibold text-slate-500 sm:inline dark:border-white/10 dark:bg-white/5 dark:text-slate-400">Ctrl K</kbd>
        </button>

        <div class="ml-auto flex shrink-0 items-center gap-1.5">
            {{-- Thème --}}
            <button type="button" x-on:click="$store.theme.cycle()" class="rounded-xl p-2 text-ink-muted transition hover:bg-slate-200/60 hover:text-ink dark:text-slate-300 dark:hover:bg-white/8 dark:hover:text-white"
                :aria-label="{ system: @js(__('ui.theme.system')), light: @js(__('ui.theme.light')), dark: @js(__('ui.theme.dark')) }[$store.theme.mode]"
                :title="{ system: @js(__('ui.theme.system')), light: @js(__('ui.theme.light')), dark: @js(__('ui.theme.dark')) }[$store.theme.mode]">
                <x-heroicon-o-computer-desktop class="size-5" x-show="$store.theme.mode === 'system'" aria-hidden="true" />
                <x-heroicon-o-sun class="size-5" x-show="$store.theme.mode === 'light'" x-cloak aria-hidden="true" />
                <x-heroicon-o-moon class="size-5" x-show="$store.theme.mode === 'dark'" x-cloak aria-hidden="true" />
            </button>

            {{-- Menu utilisateur --}}
            <x-ui.dropdown width="w-64">
                <x-slot:trigger>
                    <button type="button" class="flex items-center gap-2.5 rounded-xl p-1 pr-2 transition hover:bg-slate-200/60 dark:hover:bg-white/8" aria-haspopup="menu">
                        <span class="flex size-8 items-center justify-center rounded-full bg-night-700 text-xs font-bold text-white">{{ $user->initials() }}</span>
                        <span class="hidden text-left sm:block">
                            <span class="block max-w-36 truncate text-sm font-semibold text-ink dark:text-white">{{ $user->name }}</span>
                            <span class="block text-xs text-ink-muted dark:text-slate-400">{{ $user->roleLabel() }}</span>
                        </span>
                        <x-heroicon-m-chevron-down class="hidden size-4 text-slate-400 sm:block" aria-hidden="true" />
                    </button>
                </x-slot:trigger>

                <div class="border-b border-slate-100 px-3 py-2.5 dark:border-white/8">
                    <p class="truncate text-sm font-semibold text-ink dark:text-white">{{ $user->name }}</p>
                    <p class="truncate text-xs text-ink-muted dark:text-slate-400">{{ $user->email }}</p>
                </div>
                <div class="py-1">
                    <x-ui.dropdown-item :href="route('profile')" icon="user-circle" wire:navigate>{{ __('nav.profile') }}</x-ui.dropdown-item>
                </div>
                <form method="POST" action="{{ route('logout') }}" class="border-t border-slate-100 pt-1 dark:border-white/8">
                    @csrf
                    <x-ui.dropdown-item icon="arrow-right-start-on-rectangle" onclick="this.closest('form').submit()">{{ __('auth_pages.logout') }}</x-ui.dropdown-item>
                </form>
            </x-ui.dropdown>
        </div>
    </div>
</header>
