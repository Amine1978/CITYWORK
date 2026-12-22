<x-layouts.guest :title="__('auth_pages.two_factor.title')">
    <div x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }">
        <span class="mb-6 flex size-12 items-center justify-center rounded-2xl bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300">
            <x-heroicon-o-shield-check class="size-7" aria-hidden="true" />
        </span>
        <h1 class="text-3xl font-bold text-ink dark:text-white">{{ __('auth_pages.two_factor.title') }}</h1>
        <p class="mt-2 text-sm text-ink-muted dark:text-slate-400" x-show="! recovery">{{ __('auth_pages.two_factor.intro_code') }}</p>
        <p class="mt-2 text-sm text-ink-muted dark:text-slate-400" x-show="recovery" x-cloak>{{ __('auth_pages.two_factor.intro_recovery') }}</p>

        <form method="POST" action="{{ route('two-factor.login') }}" class="mt-8 space-y-5">
            @csrf
            <div x-show="! recovery">
                <x-ui.field :label="__('auth_pages.two_factor.code')" for="code">
                    <x-ui.input name="code" inputmode="numeric" autocomplete="one-time-code" icon="key" autofocus x-bind:disabled="recovery" />
                </x-ui.field>
            </div>
            <div x-show="recovery" x-cloak>
                <x-ui.field :label="__('auth_pages.two_factor.recovery_code')" for="recovery_code">
                    <x-ui.input name="recovery_code" autocomplete="off" icon="lifebuoy" x-bind:disabled="! recovery" />
                </x-ui.field>
            </div>
            <x-ui.button type="submit" size="lg" class="w-full">{{ __('auth_pages.two_factor.submit') }}</x-ui.button>
        </form>

        <button type="button" class="mt-6 text-sm font-semibold text-primary-700 dark:text-primary-300" x-on:click="recovery = ! recovery">
            <span x-show="! recovery">{{ __('auth_pages.two_factor.use_recovery') }}</span>
            <span x-show="recovery" x-cloak>{{ __('auth_pages.two_factor.use_code') }}</span>
        </button>
    </div>
</x-layouts.guest>
