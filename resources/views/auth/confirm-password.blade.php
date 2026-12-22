<x-layouts.guest :title="__('auth_pages.confirm.title')">
    <h1 class="text-3xl font-bold text-ink dark:text-white">{{ __('auth_pages.confirm.title') }}</h1>
    <p class="mt-2 text-sm text-ink-muted dark:text-slate-400">{{ __('auth_pages.confirm.intro') }}</p>

    <form method="POST" action="{{ route('password.confirm.store') }}" class="mt-8 space-y-5">
        @csrf
        <x-ui.field :label="__('auth_pages.password')" for="password" required>
            <x-ui.input name="password" type="password" icon="lock-closed" required autofocus autocomplete="current-password" />
        </x-ui.field>
        <x-ui.button type="submit" size="lg" class="w-full">{{ __('auth_pages.confirm.submit') }}</x-ui.button>
    </form>
</x-layouts.guest>
