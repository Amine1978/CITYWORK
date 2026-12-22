<x-layouts.guest :title="__('auth_pages.forgot.title')">
    <h1 class="text-3xl font-bold text-ink dark:text-white">{{ __('auth_pages.forgot.title') }}</h1>
    <p class="mt-2 text-sm text-ink-muted dark:text-slate-400">{{ __('auth_pages.forgot.intro') }}</p>

    @if (session('status'))
        <div class="mt-6 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-200" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="mt-8 space-y-5">
        @csrf
        <x-ui.field :label="__('auth_pages.email')" for="email" required>
            <x-ui.input name="email" type="email" icon="envelope" :value="old('email')" required autofocus autocomplete="username" />
        </x-ui.field>
        <x-ui.button type="submit" size="lg" class="w-full">{{ __('auth_pages.forgot.submit') }}</x-ui.button>
    </form>

    <p class="mt-8 text-center text-sm"><a href="{{ route('login') }}" class="font-semibold text-primary-700 dark:text-primary-300">← {{ __('auth_pages.back_to_login') }}</a></p>
</x-layouts.guest>
