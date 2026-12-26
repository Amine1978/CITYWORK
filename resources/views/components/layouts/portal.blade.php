@php
    $liens = [
        ['portal.home', 'home', __('portal.nav.home')],
        ['portal.factures', 'document-currency-euro', __('portal.nav.factures')],
        ['portal.avis', 'calendar-days', __('portal.nav.avis')],
        ['portal.devis', 'clipboard-document-list', __('portal.nav.devis')],
        ['portal.salles', 'presentation-chart-bar', __('portal.nav.salles')],
        ['portal.flex', 'ticket', __('flex.portal.tab')],
        ['portal.courrier', 'envelope', __('courrier.portal.tab')],
        ['portal.dossier', 'folder-open', __('dossiers.portal.tab')],
        ['portal.demandes', 'wrench-screwdriver', __('demandes.portal.tab')],
        ['portal.visiteurs', 'identification', __('visiteurs.portal.tab')],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title ?? null])
</head>
<body class="min-h-screen font-sans" x-data>
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[70] focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:shadow-lg">{{ __('ui.skip_to_content') }}</a>
    <header class="sticky top-0 z-30 border-b border-slate-200/70 bg-white/85 backdrop-blur-md dark:border-white/6 dark:bg-[#0d1a1d]/85">
        <div class="mx-auto flex h-16 max-w-5xl items-center justify-between gap-4 px-4 sm:px-6">
            <a href="{{ route('portal.home') }}" class="shrink-0">@include('partials.logo', ['class' => 'text-ink dark:text-white'])</a>
            <div class="flex items-center gap-1 sm:gap-2">
                <button type="button" x-on:click="$store.theme.cycle()" class="rounded-xl p-2 text-ink-muted transition hover:bg-slate-200/60 hover:text-ink dark:text-slate-300 dark:hover:bg-white/8 dark:hover:text-white"
                    :aria-label="{ system: @js(__('ui.theme.system')), light: @js(__('ui.theme.light')), dark: @js(__('ui.theme.dark')) }[$store.theme.mode]">
                    <x-heroicon-o-computer-desktop class="size-5" x-show="$store.theme.mode === 'system'" aria-hidden="true" />
                    <x-heroicon-o-sun class="size-5" x-show="$store.theme.mode === 'light'" x-cloak aria-hidden="true" />
                    <x-heroicon-o-moon class="size-5" x-show="$store.theme.mode === 'dark'" x-cloak aria-hidden="true" />
                </button>
                <a href="{{ route('profile') }}" class="hidden max-w-48 truncate rounded-lg px-2 py-1 text-sm font-medium text-ink-muted hover:text-ink sm:block dark:text-slate-300 dark:hover:text-white">{{ auth()->user()->name }}</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-ui.button type="submit" variant="ghost" size="sm" icon="arrow-right-start-on-rectangle"><span class="max-sm:sr-only">{{ __('auth_pages.logout') }}</span></x-ui.button>
                </form>
            </div>
        </div>
        <nav class="mx-auto flex max-w-5xl gap-x-1 overflow-x-auto px-4 sm:px-6 lg:flex-wrap lg:overflow-visible" x-init="$el.querySelector('[aria-current=page]')?.scrollIntoView({ block: 'nearest', inline: 'center' })" aria-label="{{ __('portal.nav.label') }}">
            @foreach ($liens as [$route, $icone, $libelle])
                @php $actif = request()->routeIs($route); @endphp
                <a href="{{ route($route) }}" @if ($actif) aria-current="page" @endif
                    @class(['inline-flex items-center gap-2 border-b-2 px-2.5 py-2.5 text-sm font-medium whitespace-nowrap transition duration-150',
                        'border-primary-600 text-primary-700 dark:border-primary-400 dark:text-primary-300' => $actif,
                        'border-transparent text-ink-muted hover:border-slate-300 hover:text-ink dark:text-slate-400 dark:hover:text-white' => ! $actif])>
                    <x-dynamic-component :component="'heroicon-o-'.$icone" class="size-4.5" aria-hidden="true" />{{ $libelle }}
                </a>
            @endforeach
        </nav>
    </header>
    <main id="contenu" class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
        {{ $slot }}
    </main>
    <x-ui.toasts />
    @livewireScriptConfig
</body>
</html>
