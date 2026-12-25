<div>
    <x-ui.page-header :title="__('users.title')" :description="__('users.description')" icon="user-group">
        <x-slot:actions>
            <x-ui.button icon="user-plus" wire:click="create">{{ __('users.invite') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.table :paginator="$this->users">
        <x-slot:toolbar>
            <div class="w-full sm:w-72">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('users.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-44">
                <x-ui.select wire:model.live="role" :aria-label="__('users.fields.role')">
                    <option value="">{{ __('users.all_roles') }}</option>
                    @foreach ($roles as $r)
                        <option value="{{ $r->value }}">{{ $r->label() }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="w-full sm:w-44">
                <x-ui.select wire:model.live="status" :aria-label="__('users.fields.status')">
                    <option value="">{{ __('users.all_status') }}</option>
                    <option value="actif">{{ __('users.status.active') }}</option>
                    <option value="invite">{{ __('users.status.invited') }}</option>
                    <option value="inactif">{{ __('users.status.inactive') }}</option>
                </x-ui.select>
            </div>
            <div wire:loading.delay class="ml-auto text-xs text-ink-muted dark:text-slate-400">{{ __('users.loading') }}</div>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th sort="name" :field="$sortField" :direction="$sortDirection">{{ __('users.fields.name') }}</x-ui.th>
            <x-ui.th>{{ __('users.fields.role') }}</x-ui.th>
            <x-ui.th>{{ __('users.fields.status') }}</x-ui.th>
            <x-ui.th sort="last_login_at" :field="$sortField" :direction="$sortDirection">{{ __('users.fields.last_login') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->users as $user)
            <tr wire:key="user-{{ $user->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td>
                    <div class="flex items-center gap-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full {{ $user->is_active ? 'bg-primary-100 text-primary-800 dark:bg-primary-400/15 dark:text-primary-200' : 'bg-slate-100 text-slate-500 dark:bg-white/8' }} text-xs font-bold">{{ $user->initials() }}</span>
                        <div class="min-w-0">
                            <p class="truncate font-semibold">{{ $user->name }} @if ($user->is(auth()->user()))<span class="text-xs font-normal text-ink-muted">({{ __('users.you') }})</span>@endif</p>
                            <p class="truncate text-xs text-ink-muted dark:text-slate-400">{{ $user->email }}</p>
                        </div>
                    </div>
                </x-ui.td>
                <x-ui.td>
                    @php $role = $user->primaryRole(); @endphp
<div class="flex flex-wrap items-center gap-1.5">
                                        <x-ui.badge :color="match ($role) { \App\Enums\Role::Admin => 'info', \App\Enums\Role::Comptable => 'primary', default => 'neutral' }">{{ $user->roleLabel() }}</x-ui.badge>
                    @php $e = $ecarts[$user->id] ?? ['ajoutes' => 0, 'retires' => 0]; @endphp
                    @if ($e['ajoutes'] + $e['retires'] > 0)
                        <button type="button" wire:click="ouvrirDroits({{ $user->id }})" class="rounded-full" title="{{ __('droits.adjusted_title', ['plus' => $e['ajoutes'], 'moins' => $e['retires']]) }}">
                            <x-ui.badge color="warning" icon="adjustments-horizontal">{{ __('droits.adjusted', ['plus' => $e['ajoutes'], 'moins' => $e['retires']]) }}</x-ui.badge>
                        </button>
                    @endif
                    </div>
                </x-ui.td>
                <x-ui.td>
                    @if (! $user->is_active)
                        <x-ui.badge color="danger" dot>{{ __('users.status.inactive') }}</x-ui.badge>
                    @elseif (! $user->email_verified_at)
                        <x-ui.badge color="warning" dot>{{ __('users.status.invited') }}</x-ui.badge>
                    @else
                        <x-ui.badge color="success" dot>{{ __('users.status.active') }}</x-ui.badge>
                    @endif
                    @if ($user->two_factor_confirmed_at || $user->deuxFacteursObligatoire())
                        <span class="mt-1 block text-xs">
                            @if ($user->two_factor_confirmed_at)
                                <span class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-300"><x-heroicon-o-shield-check class="size-3.5" aria-hidden="true" />{{ __('securite.deux_facteurs.colonne') }} : {{ __('securite.deux_facteurs.active') }}</span>
                            @elseif ($user->deuxFacteursBloque())
                                <span class="inline-flex items-center gap-1 font-semibold text-red-700 dark:text-red-300"><x-heroicon-o-shield-exclamation class="size-3.5" aria-hidden="true" />{{ __('securite.deux_facteurs.en_retard') }}</span>
                            @else
                                <span class="inline-flex items-center gap-1 text-amber-700 dark:text-amber-300"><x-heroicon-o-shield-exclamation class="size-3.5" aria-hidden="true" />{{ $user->deuxFacteursEcheance() ? __('securite.deux_facteurs.a_activer', ['date' => $user->deuxFacteursEcheance()->setTimezone('Africa/Tunis')->format('d/m/Y')]) : __('securite.deux_facteurs.jamais') }}</span>
                            @endif
                        </span>
                    @endif
                </x-ui.td>
                <x-ui.td class="whitespace-nowrap text-ink-muted dark:text-slate-400">
                    {{ $user->last_login_at ? \App\Support\Fmt::dateTime($user->last_login_at) : __('users.never') }}
                </x-ui.td>
                <x-ui.td align="right">
                    <x-ui.dropdown width="w-56">
                        <x-slot:trigger>
                            <x-ui.button variant="ghost" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions').' — '.$user->name" />
                        </x-slot:trigger>
                        <x-ui.dropdown-item icon="pencil-square" wire:click="edit({{ $user->id }})">{{ __('ui.edit') }}</x-ui.dropdown-item>
                        @if ($user->isStaff())
                            <x-ui.dropdown-item icon="shield-check" wire:click="ouvrirDroits({{ $user->id }})">{{ __('droits.open') }}</x-ui.dropdown-item>
                        @endif
                        @if (! $user->email_verified_at && $user->is_active)
                            <x-ui.dropdown-item icon="paper-airplane" wire:click="resendInvitation({{ $user->id }})">{{ __('users.resend') }}</x-ui.dropdown-item>
                        @endif
                        @if ($canReinitialiser && $user->two_factor_secret && ! $user->is(auth()->user()))
                            <x-ui.dropdown-item icon="key" wire:click="confirmerReinitialisation({{ $user->id }})">{{ __('securite.deux_facteurs.reinitialiser') }}</x-ui.dropdown-item>
                        @endif
                        @unless ($user->is(auth()->user()))
                            <x-ui.dropdown-item :icon="$user->is_active ? 'no-symbol' : 'check-circle'" :tone="$user->is_active ? 'danger' : 'default'" wire:click="confirmToggle({{ $user->id }})">
                                {{ $user->is_active ? __('users.deactivate') : __('users.activate') }}
                            </x-ui.dropdown-item>
                        @endunless
                    </x-ui.dropdown>
                </x-ui.td>
            </tr>
        @empty
            <tr>
                <td colspan="5">
                    <x-ui.empty-state :title="__('users.empty_title')" :description="__('users.empty_text')" illustration="search" />
                </td>
            </tr>
        @endforelse
    </x-ui.table>

    {{-- Tiroir : inviter / modifier --}}
    <x-ui.drawer wire:model="showDrawer" :title="$form->userId ? __('users.edit_title') : __('users.invite_title')" :description="$form->userId ? null : __('users.invite_hint')">
        <form id="user-form" wire:submit="save" class="space-y-5">
            <x-ui.field :label="__('users.fields.name')" for="form.name" required>
                <x-ui.input id="form.name" wire:model="form.name" maxlength="120" autocomplete="off" />
            </x-ui.field>
            <x-ui.field :label="__('users.fields.email')" for="form.email" required>
                <x-ui.input id="form.email" type="email" wire:model="form.email" maxlength="190" icon="envelope" autocomplete="off" />
            </x-ui.field>
            <fieldset class="space-y-2">
                <legend class="mb-1.5 text-sm font-medium text-ink dark:text-slate-200">{{ __('users.fields.role') }} <span class="text-red-600" aria-hidden="true">*</span></legend>
                @foreach (\App\Enums\Role::staff() as $r)
                    <label class="flex cursor-pointer gap-3 rounded-xl border border-slate-200 p-3 transition duration-150 hover:border-slate-300 has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50/60 dark:border-white/10 dark:has-[:checked]:bg-primary-400/10">
                        <input type="radio" value="{{ $r->value }}" wire:model="form.role" class="mt-0.5 border-slate-300 text-primary-600 focus:ring-primary-500/30">
                        <span>
                            <span class="block text-sm font-semibold text-ink dark:text-white">{{ $r->label() }}</span>
                            <span class="block text-xs text-ink-muted dark:text-slate-400">{{ $r->description() }}</span>
                        </span>
                    </label>
                @endforeach
                @if ($form->userId)<p class="text-xs text-ink-muted dark:text-slate-400">{{ __('droits.role_change_hint') }}</p>@endif
                @error('form.role')<p class="text-xs font-medium text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
            </fieldset>
            <div x-show="['admin', 'comptable'].includes($wire.form.role)" x-cloak>
                <x-ui.checkbox id="form-deux-facteurs" wire:model="form.deux_facteurs_obligatoire" :label="__('securite.deux_facteurs.case')" :description="__('securite.deux_facteurs.case_hint', ['jours' => config('citywork.securite.deux_facteurs_delai_jours', 7)])" />
            </div>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="user-form" :icon="$form->userId ? 'check' : 'paper-airplane'" loading="save">
                {{ $form->userId ? __('ui.save') : __('users.send_invitation') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>

    {{-- Tiroir : droits de l'utilisateur (rôle + ajustements) --}}
    <x-ui.drawer wire:model="showDroitsDrawer" width="max-w-2xl" :title="__('droits.title', ['name' => $this->droitsUser?->name])" :description="__('droits.description', ['role' => $this->droitsUser?->roleLabel()])">
        @if ($this->droitsUser)
            <form id="droits-form" wire:submit="enregistrerDroits" class="space-y-6">
                <div class="flex flex-wrap items-center gap-3 text-xs text-ink-muted dark:text-slate-400">
                    <span class="inline-flex items-center gap-1.5"><x-ui.badge color="primary">{{ __('droits.legend.added') }}</x-ui.badge>{{ __('droits.legend.added_text') }}</span>
                    <span class="inline-flex items-center gap-1.5"><x-ui.badge color="warning">{{ __('droits.legend.removed') }}</x-ui.badge>{{ __('droits.legend.removed_text') }}</span>
                </div>
                @error('droits')<p class="rounded-lg bg-red-50 px-3 py-2 text-sm font-medium text-red-700 dark:bg-red-400/10 dark:text-red-300" role="alert">{{ $message }}</p>@enderror

                @foreach ($grille as $rubrique => $permissions)
                    <fieldset class="rounded-2xl border border-slate-200 p-4 dark:border-white/10" wire:key="rub-{{ $rubrique }}">
                        <legend class="px-1 text-sm font-semibold text-ink dark:text-white">{{ __('droits.rubriques.'.$rubrique) }}</legend>
                        <div class="mt-1 grid gap-2 sm:grid-cols-2 [&>*]:min-w-0">
                            @foreach ($permissions as $p)
                                @php
                                    $duRole = in_array($p->value, $droitsRole, true);
                                    $coche = in_array($p->value, $droitsCoches, true);
                                @endphp
                                <label class="flex min-w-0 cursor-pointer items-start gap-3 rounded-xl p-2 transition duration-150 hover:bg-slate-50 dark:hover:bg-white/4" wire:key="perm-{{ $p->value }}">
                                    <input type="checkbox" value="{{ $p->value }}" wire:model.live="droitsCoches" class="mt-0.5 size-4 shrink-0 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                                    <span class="min-w-0">
                                        <span class="flex flex-wrap items-center gap-1.5 text-sm font-medium text-ink dark:text-slate-100">
                                            {{ $p->label() }}
                                            @if ($coche && ! $duRole)<x-ui.badge color="primary">{{ __('droits.legend.added') }}</x-ui.badge>@endif
                                            @if (! $coche && $duRole)<x-ui.badge color="warning">{{ __('droits.legend.removed') }}</x-ui.badge>@endif
                                        </span>
                                        <span class="block text-xs text-ink-muted dark:text-slate-400">{{ $p->description() }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </form>
        @endif
        <x-slot:footer>
            <x-ui.button variant="ghost" icon="arrow-uturn-left" wire:click="droitsDuRole" class="mr-auto">{{ __('droits.reset') }}</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="droits-form" icon="check" loading="enregistrerDroits">{{ __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>

    {{-- Confirmation activation / désactivation --}}
    <x-ui.modal wire:model="showToggleModal"
        :title="$this->toggling?->is_active ? __('users.deactivate_confirm_title') : __('users.activate_confirm_title')"
        :icon="$this->toggling?->is_active ? 'no-symbol' : 'check-circle'"
        :tone="$this->toggling?->is_active ? 'danger' : 'primary'">
        <p class="text-sm text-ink-muted dark:text-slate-300">
            {{ $this->toggling?->is_active ? __('users.deactivate_confirm_text', ['name' => $this->toggling?->name]) : __('users.activate_confirm_text', ['name' => $this->toggling?->name]) }}
        </p>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button :variant="$this->toggling?->is_active ? 'danger' : 'primary'" wire:click="toggleActive" loading="toggleActive">
                {{ $this->toggling?->is_active ? __('users.deactivate') : __('users.activate') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Réinitialisation de la double authentification --}}
    <x-ui.modal wire:model="showReinitialiser" :title="__('securite.deux_facteurs.reinitialiser')" icon="key" tone="warning">
        <p class="mb-4 text-sm text-ink-muted dark:text-slate-300">{{ __('securite.deux_facteurs.reinitialiser_texte', ['name' => $this->reinitialisant?->name]) }}</p>
        <form id="reinit-2fa-form" wire:submit="reinitialiserDeuxFacteurs">
            <x-ui.field :label="__('securite.deux_facteurs.mot_de_passe')" for="motDePasseAdmin" error="motDePasseAdmin" required>
                <x-ui.input id="motDePasseAdmin" type="password" wire:model="motDePasseAdmin" autocomplete="current-password" />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="reinit-2fa-form" variant="danger" loading="reinitialiserDeuxFacteurs">{{ __('securite.deux_facteurs.reinitialiser') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
