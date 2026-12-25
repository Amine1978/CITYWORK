<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title ?? null])
</head>
<body class="min-h-screen font-sans" x-data>
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[70] focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:shadow-lg">{{ __('ui.skip_to_content') }}</a>

    @php $menu = \App\Support\Navigation::for(auth()->user()); @endphp

    {{-- Barre latérale (bureau) --}}
    <aside class="no-print fixed inset-y-0 left-0 z-40 hidden flex-col bg-primary-800 text-white transition-[width] duration-200 ease-out lg:flex dark:bg-primary-950 dark:border-r dark:border-white/6"
        :class="$store.sidebar.collapsed ? 'w-[76px]' : 'w-[260px]'">
        @include('partials.sidebar', ['menu' => $menu])
    </aside>

    {{-- Barre latérale (mobile / tablette) --}}
    <div class="no-print lg:hidden" x-show="$store.sidebar.mobileOpen" x-cloak>
        <div class="fixed inset-0 z-40 bg-ink/50" x-transition.opacity x-on:click="$store.sidebar.mobileOpen = false"></div>
        <aside class="fixed inset-y-0 left-0 z-50 flex w-[280px] flex-col bg-primary-800 text-white shadow-2xl dark:bg-primary-950"
            x-show="$store.sidebar.mobileOpen"
            x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="-translate-x-full" x-transition:enter-end="translate-x-0"
            x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="translate-x-0" x-transition:leave-end="-translate-x-full"
            x-trap.noscroll="$store.sidebar.mobileOpen" x-on:keydown.escape.window="$store.sidebar.mobileOpen = false">
            @include('partials.sidebar', ['menu' => $menu, 'mobile' => true])
        </aside>
    </div>

    <div class="transition-[padding] duration-200 ease-out" :class="$store.sidebar.collapsed ? 'lg:pl-[76px]' : 'lg:pl-[260px]'">
        @include('partials.topbar')

        <main id="contenu" class="print-full mx-auto max-w-7xl px-4 pt-6 pb-16 sm:px-6 lg:px-8">
            @if (auth()->user()?->doitActiverDeuxFacteurs() && ! request()->routeIs('profile'))
                <div class="no-print mb-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200 dark:bg-amber-400/10 dark:text-amber-100 dark:ring-amber-400/20" role="status">
                    <span class="flex items-center gap-2"><x-heroicon-o-shield-exclamation class="size-5 shrink-0" aria-hidden="true" />{{ __('securite.deux_facteurs.bandeau', ['date' => auth()->user()->deuxFacteursEcheance()?->setTimezone('Africa/Tunis')->format('d/m/Y')]) }}</span>
                    <a href="{{ route('profile') }}" wire:navigate class="font-semibold underline">{{ __('securite.deux_facteurs.activer') }}</a>
                </div>
            @endif
            {{ $slot }}
        </main>
    </div>

    <livewire:command-palette />
    <x-ui.toasts />

    @livewireScriptConfig
</body>
</html>
