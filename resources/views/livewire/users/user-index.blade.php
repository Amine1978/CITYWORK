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
                    <x-ui.badge :color="match ($role) { \App\Enums\Role::Admin => 'info', \App\Enums\Role::Comptable => 'primary', default => 'neutral' }">{{ $user->roleLabel() }}</x-ui.badge>
                </x-ui.td>
                <x-ui.td>
                    @if (! $user->is_active)
                        <x-ui.badge color="danger" dot>{{ __('users.status.inactive') }}</x-ui.badge>
                    @elseif (! $user->email_verified_at)
                        <x-ui.badge color="warning" dot>{{ __('users.status.invited') }}</x-ui.badge>
                    @else
                        <x-ui.badge color="success" dot>{{ __('users.status.active') }}</x-ui.badge>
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
                        @if (! $user->email_verified_at && $user->is_active)
                            <x-ui.dropdown-item icon="paper-airplane" wire:click="resendInvitation({{ $user->id }})">{{ __('users.resend') }}</x-ui.dropdown-item>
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
                @error('form.role')<p class="text-xs font-medium text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
            </fieldset>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="user-form" :icon="$form->userId ? 'check' : 'paper-airplane'" loading="save">
                {{ $form->userId ? __('ui.save') : __('users.send_invitation') }}
            </x-ui.button>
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
</div>
