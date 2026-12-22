<x-layouts.guest :title="__('auth_pages.verify.title')">
    <x-ui.illustration name="mail" class="mb-6 h-24 w-auto" />
    <h1 class="text-3xl font-bold text-ink dark:text-white">{{ __('auth_pages.verify.title') }}</h1>
    <p class="mt-2 text-sm text-ink-muted dark:text-slate-400">{{ __('auth_pages.verify.intro') }}</p>

    @if (session('status') === 'verification-link-sent')
        <div class="mt-6 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-200" role="status">{{ __('auth_pages.verify.sent') }}</div>
    @endif

    <div class="mt-8 flex flex-wrap items-center gap-3">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <x-ui.button type="submit">{{ __('auth_pages.verify.resend') }}</x-ui.button>
        </form>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-ui.button type="submit" variant="ghost">{{ __('auth_pages.logout') }}</x-ui.button>
        </form>
    </div>
</x-layouts.guest>
