<x-layouts.guest :title="__('auth_pages.login.title')">
    <h1 class="text-3xl font-bold text-ink dark:text-white">{{ __('auth_pages.login.heading') }}</h1>
    <p class="mt-2 text-sm text-ink-muted dark:text-slate-400">{{ __('auth_pages.login.intro') }}</p>

    @if (session('status'))
        <div class="mt-6 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-200" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
        @csrf
        <x-ui.field :label="__('auth_pages.email')" for="email" required>
            <x-ui.input name="email" type="email" icon="envelope" :value="old('email')" required autofocus autocomplete="username" />
        </x-ui.field>

        <x-ui.field :label="__('auth_pages.password')" for="password" required>
            <x-ui.input name="password" type="password" icon="lock-closed" required autocomplete="current-password" />
        </x-ui.field>

        <div class="flex items-center justify-between gap-4">
            <x-ui.checkbox name="remember" id="remember" :label="__('auth_pages.login.remember')" />
            <a href="{{ route('password.request') }}" class="text-sm font-semibold text-primary-700 hover:text-primary-800 dark:text-primary-300">{{ __('auth_pages.login.forgot') }}</a>
        </div>

        <x-ui.button type="submit" size="lg" class="w-full" icon-right="arrow-right">{{ __('auth_pages.login.submit') }}</x-ui.button>
    </form>

    <p class="mt-8 text-center text-sm text-ink-muted dark:text-slate-400">{{ __('auth_pages.login.no_account') }}</p>
</x-layouts.guest>
