@php
    $u = $this->user;
    $twoFactorPending = $u->two_factor_secret && ! $u->two_factor_confirmed_at;
    $twoFactorOn = (bool) $u->two_factor_confirmed_at;
@endphp
<div>
    <x-ui.page-header :title="__('profile.title')" :description="__('profile.description')" icon="user-circle" />

    @if ($u->doitActiverDeuxFacteurs())
        <div @class(['mb-6 flex items-start gap-3 rounded-2xl px-4 py-3 text-sm', 'bg-red-50 text-red-900 ring-1 ring-red-200 dark:bg-red-400/10 dark:text-red-100 dark:ring-red-400/20' => $u->deuxFacteursBloque(), 'bg-amber-50 text-amber-900 ring-1 ring-amber-200 dark:bg-amber-400/10 dark:text-amber-100 dark:ring-amber-400/20' => ! $u->deuxFacteursBloque()]) role="alert">
            <x-heroicon-o-shield-exclamation class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <div>
                <p class="font-semibold">{{ $u->deuxFacteursBloque() ? __('securite.deux_facteurs.bloque_titre') : __('securite.deux_facteurs.rappel_titre', ['date' => $u->deuxFacteursEcheance()?->setTimezone('Africa/Tunis')->format('d/m/Y')]) }}</p>
                <p class="mt-0.5">{{ __('securite.deux_facteurs.explication') }}</p>
            </div>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Informations --}}
        <x-ui.card :title="__('profile.info')" :description="__('profile.info_hint')">
            <form id="profile-form" wire:submit="updateProfile" class="space-y-5">
                <x-ui.field :label="__('users.fields.name')" for="name" required>
                    <x-ui.input id="name" wire:model="name" maxlength="120" autocomplete="name" />
                </x-ui.field>
                <x-ui.field :label="__('auth_pages.email')" for="email" required :hint="__('profile.email_hint')">
                    <x-ui.input id="email" type="email" wire:model="email" maxlength="190" icon="envelope" autocomplete="email" />
                </x-ui.field>
                <div class="flex items-center gap-2 text-sm text-ink-muted dark:text-slate-400">
                    <x-heroicon-o-shield-check class="size-4.5" aria-hidden="true" />{{ __('profile.role', ['role' => $u->roleLabel()]) }}
                </div>
            </form>
            <x-slot:footer>
                <x-ui.button type="submit" form="profile-form" icon="check" loading="updateProfile">{{ __('ui.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.card>

        {{-- Mot de passe --}}
        <x-ui.card :title="__('profile.password')" :description="__('auth_pages.password_rules')">
            <form id="password-form" wire:submit="updatePassword" class="space-y-5">
                <x-ui.field :label="__('auth_pages.current_password')" for="current_password" required>
                    <x-ui.input id="current_password" type="password" wire:model="current_password" autocomplete="current-password" />
                </x-ui.field>
                <x-ui.field :label="__('auth_pages.new_password')" for="password" required>
                    <x-ui.input id="password" type="password" wire:model="password" autocomplete="new-password" />
                </x-ui.field>
                <x-ui.field :label="__('auth_pages.password_confirmation')" for="password_confirmation" required>
                    <x-ui.input id="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password" />
                </x-ui.field>
            </form>
            <x-slot:footer>
                <x-ui.button type="submit" form="password-form" icon="key" loading="updatePassword">{{ __('profile.update_password') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.card>

        {{-- Double authentification --}}
        @if ($this->offersTwoFactor())
            <x-ui.card :title="__('profile.two_factor.title')" :description="__('profile.two_factor.description')" class="lg:col-span-2">
                <x-slot:actions>
                    @if ($twoFactorOn)
                        <x-ui.badge color="success" dot>{{ __('profile.two_factor.on') }}</x-ui.badge>
                    @else
                        <x-ui.badge color="warning" dot>{{ __('profile.two_factor.off') }}</x-ui.badge>
                    @endif
                </x-slot:actions>

                @if ($twoFactorPending)
                    <div class="grid gap-6 md:grid-cols-[auto_1fr] md:items-start">
                        <div class="rounded-2xl border border-slate-200 bg-white p-3 dark:border-white/10" aria-label="{{ __('profile.two_factor.qr') }}">
                            {!! $u->twoFactorQrCodeSvg() !!}
                        </div>
                        <div class="space-y-4">
                            <p class="text-sm text-ink dark:text-slate-200">{{ __('profile.two_factor.scan') }}</p>
                            <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('profile.two_factor.manual') }}
                                <code class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[0.75rem] dark:bg-white/8">{{ decrypt($u->two_factor_secret) }}</code></p>
                            <form wire:submit="confirmTwoFactor" class="flex flex-wrap items-end gap-3">
                                <x-ui.field :label="__('auth_pages.two_factor.code')" for="code" class="w-44">
                                    <x-ui.input id="code" wire:model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" />
                                </x-ui.field>
                                <x-ui.button type="submit" icon="check" loading="confirmTwoFactor">{{ __('profile.two_factor.confirm') }}</x-ui.button>
                                <x-ui.button variant="ghost" wire:click="requireTwoFactorAction('disable')">{{ __('ui.cancel') }}</x-ui.button>
                            </form>
                        </div>
                    </div>
                @elseif ($twoFactorOn)
                    <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('profile.two_factor.on_text') }}</p>
                    @if ($showRecoveryCodes)
                        <div class="mt-4 rounded-xl bg-amber-50 p-4 dark:bg-amber-400/10">
                            <p class="text-sm font-semibold text-amber-900 dark:text-amber-200">{{ __('profile.two_factor.recovery_title') }}</p>
                            <p class="mt-1 text-xs text-amber-800 dark:text-amber-200/80">{{ __('profile.two_factor.recovery_text') }}</p>
                            <ul class="mt-3 grid grid-cols-2 gap-1.5 font-mono text-sm sm:grid-cols-4">
                                @foreach ($u->recoveryCodes() as $rc)
                                    <li class="rounded-lg bg-white/80 px-2 py-1 text-ink dark:bg-black/20 dark:text-amber-50">{{ $rc }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="mt-5 flex flex-wrap gap-2">
                        @unless ($showRecoveryCodes)
                            <x-ui.button variant="secondary" icon="eye" wire:click="requireTwoFactorAction('show')">{{ __('profile.two_factor.show_codes') }}</x-ui.button>
                        @endunless
                        <x-ui.button variant="secondary" icon="arrow-path" wire:click="requireTwoFactorAction('regenerate')">{{ __('profile.two_factor.regenerate') }}</x-ui.button>
                        @if (! $u->deuxFacteursObligatoire())
                            <x-ui.button variant="danger-soft" icon="no-symbol" wire:click="requireTwoFactorAction('disable')">{{ __('profile.two_factor.disable') }}</x-ui.button>
                        @endif
                    </div>
                @else
                    <p class="text-sm text-ink-muted dark:text-slate-300">{{ $u->deuxFacteursObligatoire() ? __('securite.deux_facteurs.obligatoire_texte') : __('profile.two_factor.off_text') }}</p>
                    <x-ui.button class="mt-5" icon="shield-check" wire:click="requireTwoFactorAction('enable')">{{ __('profile.two_factor.enable') }}</x-ui.button>
                @endif
            </x-ui.card>
        @endif
    </div>

    <x-ui.modal wire:model="showPasswordModal" :title="__('auth_pages.confirm.title')" :description="__('auth_pages.confirm.intro')" icon="lock-closed">
        <form id="confirm-password-form" wire:submit="confirmUserPassword">
            <x-ui.field :label="__('auth_pages.password')" for="confirmPassword">
                <x-ui.input id="confirmPassword" type="password" wire:model="confirmPassword" autocomplete="current-password" />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="confirm-password-form" loading="confirmUserPassword">{{ __('auth_pages.confirm.submit') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
