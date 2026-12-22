<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title ?? null])
</head>
<body class="min-h-screen font-sans" x-data>
    <header class="border-b border-slate-200/70 bg-white/80 backdrop-blur-md dark:border-white/6 dark:bg-[#0d1a1d]/85">
        <div class="mx-auto flex h-16 max-w-5xl items-center justify-between gap-4 px-4 sm:px-6">
            <a href="{{ route('portal.home') }}">@include('partials.logo', ['class' => 'text-ink dark:text-white'])</a>
            <div class="flex items-center gap-2">
                <a href="{{ route('profile') }}" class="text-sm font-medium text-ink-muted hover:text-ink dark:text-slate-300">{{ auth()->user()->name }}</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-ui.button type="submit" variant="ghost" size="sm" icon="arrow-right-start-on-rectangle">{{ __('auth_pages.logout') }}</x-ui.button>
                </form>
            </div>
        </div>
    </header>
    <main id="contenu" class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
        <h1 class="mb-6 text-2xl font-bold text-ink dark:text-white">{{ __('portal.title') }}</h1>
        {{ $slot }}
    </main>
    <x-ui.toasts />
    @livewireScriptConfig
</body>
</html>
