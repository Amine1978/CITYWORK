<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title ?? null])
</head>
<body class="min-h-screen font-sans">
    <div class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
        {{-- Panneau d'ambiance --}}
        <aside class="relative hidden overflow-hidden bg-primary-800 p-12 text-white lg:flex lg:flex-col lg:justify-between">
            <div class="pointer-events-none absolute -top-24 -right-24 size-96 rounded-full bg-primary-600/50 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-32 -left-20 size-[28rem] rounded-full bg-accent-400/20 blur-3xl"></div>

            <a href="{{ url('/') }}" class="relative">@include('partials.logo', ['class' => 'text-white', 'fond' => 'sombre', 'grand' => true])</a>

            <div class="relative max-w-md">
                <x-ui.illustration name="desk" class="mb-10 h-48 w-auto [&_.fill-white]:fill-white/95" />
                <h2 class="font-display text-4xl leading-tight font-bold">{{ __('auth_pages.tagline_title') }}</h2>
                <p class="mt-4 text-lg text-primary-100/90">{{ __('auth_pages.tagline_text') }}</p>
            </div>

            <ul class="relative flex flex-wrap gap-2 text-sm text-primary-50/90">
                @foreach (__('auth_pages.tagline_features') as $feature)
                    <li class="rounded-full bg-white/10 px-3 py-1 ring-1 ring-white/15">{{ $feature }}</li>
                @endforeach
            </ul>
        </aside>

        {{-- Formulaire --}}
        <main class="flex flex-col justify-center px-6 py-12 sm:px-12">
            <div class="mx-auto w-full max-w-sm animate-fade-in">
                <a href="{{ url('/') }}" class="mb-10 inline-block lg:hidden">@include('partials.logo', ['class' => 'text-ink dark:text-white'])</a>
                {{ $slot }}
            </div>
            <div class="mx-auto mt-10 flex w-full max-w-sm items-center justify-between text-xs text-ink-muted dark:text-slate-400">
                <span>© {{ now()->year }} {{ config('app.name') }}</span>
                <button type="button" x-data x-on:click="$store.theme.cycle()" class="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 hover:bg-slate-200/60 dark:hover:bg-white/8">
                    <x-heroicon-o-swatch class="size-4" aria-hidden="true" />{{ __('ui.theme.toggle') }}
                </button>
            </div>
        </main>
    </div>

    <x-ui.toasts />
    @livewireScriptConfig
</body>
</html>
