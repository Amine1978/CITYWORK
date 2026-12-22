<div>
    <h1 class="text-3xl font-bold text-ink dark:text-white">{{ __('users.accept.title') }}</h1>

    @if (! $valid)
        <div class="mt-6 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800 dark:bg-red-400/10 dark:text-red-200" role="alert">{{ __('users.accept.invalid') }}</div>
        <p class="mt-8 text-sm"><a href="{{ route('login') }}" class="font-semibold text-primary-700 dark:text-primary-300">← {{ __('auth_pages.back_to_login') }}</a></p>
    @else
        <p class="mt-2 text-sm text-ink-muted dark:text-slate-400">{{ __('users.accept.intro') }}</p>

        <form wire:submit="accept" class="mt-8 space-y-5">
            <x-ui.field :label="__('auth_pages.email')" for="email">
                <x-ui.input id="email" type="email" :value="$email" icon="envelope" disabled />
            </x-ui.field>
            <x-ui.field :label="__('auth_pages.new_password')" for="password" required :hint="__('auth_pages.password_rules')">
                <x-ui.input id="password" type="password" wire:model="password" icon="lock-closed" required autofocus autocomplete="new-password" />
            </x-ui.field>
            <x-ui.field :label="__('auth_pages.password_confirmation')" for="password_confirmation" required>
                <x-ui.input id="password_confirmation" type="password" wire:model="password_confirmation" icon="lock-closed" required autocomplete="new-password" />
            </x-ui.field>
            <x-ui.button type="submit" size="lg" class="w-full" loading="accept">{{ __('users.accept.submit') }}</x-ui.button>
        </form>
    @endif
</div>
