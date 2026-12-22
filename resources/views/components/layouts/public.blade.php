{{-- Mise en page publique (signature d'un contrat par lien, sans compte). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title ?? null])
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
</head>
<body class="min-h-screen font-sans" x-data>
    <a href="#contenu" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[70] focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:shadow-lg">{{ __('ui.skip_to_content') }}</a>
    <header class="border-b border-slate-200/70 bg-white/85 dark:border-white/6 dark:bg-[#0d1a1d]/85">
        <div class="mx-auto flex h-16 max-w-4xl items-center justify-between gap-4 px-4 sm:px-6">
            @include('partials.logo', ['class' => 'text-ink dark:text-white'])
            <button type="button" x-on:click="$store.theme.cycle()" class="rounded-xl p-2 text-ink-muted transition hover:bg-slate-200/60 hover:text-ink dark:text-slate-300 dark:hover:bg-white/8 dark:hover:text-white"
                :aria-label="{ system: @js(__('ui.theme.system')), light: @js(__('ui.theme.light')), dark: @js(__('ui.theme.dark')) }[$store.theme.mode]">
                <x-heroicon-o-computer-desktop class="size-5" x-show="$store.theme.mode === 'system'" aria-hidden="true" />
                <x-heroicon-o-sun class="size-5" x-show="$store.theme.mode === 'light'" x-cloak aria-hidden="true" />
                <x-heroicon-o-moon class="size-5" x-show="$store.theme.mode === 'dark'" x-cloak aria-hidden="true" />
            </button>
        </div>
    </header>
    <main id="contenu" class="mx-auto max-w-4xl px-4 py-8 sm:px-6">
        {{ $slot }}
    </main>
    <x-ui.toasts />
    @livewireScriptConfig
</body>
</html>
