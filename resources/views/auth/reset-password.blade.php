<x-layouts.guest :title="__('auth_pages.reset.title')">
    <h1 class="text-3xl font-bold text-ink dark:text-white">{{ __('auth_pages.reset.title') }}</h1>
    <p class="mt-2 text-sm text-ink-muted dark:text-slate-400">{{ __('auth_pages.reset.intro') }}</p>

    <form method="POST" action="{{ route('password.update') }}" class="mt-8 space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-ui.field :label="__('auth_pages.email')" for="email" required>
            <x-ui.input name="email" type="email" icon="envelope" :value="old('email', $request->email)" required autocomplete="username" />
        </x-ui.field>
        <x-ui.field :label="__('auth_pages.new_password')" for="password" required :hint="__('auth_pages.password_rules')">
            <x-ui.input name="password" type="password" icon="lock-closed" required autofocus autocomplete="new-password" />
        </x-ui.field>
        <x-ui.field :label="__('auth_pages.password_confirmation')" for="password_confirmation" required>
            <x-ui.input name="password_confirmation" type="password" icon="lock-closed" required autocomplete="new-password" />
        </x-ui.field>
        <x-ui.button type="submit" size="lg" class="w-full">{{ __('auth_pages.reset.submit') }}</x-ui.button>
    </form>
</x-layouts.guest>
