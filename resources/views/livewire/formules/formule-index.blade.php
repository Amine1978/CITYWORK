<div>
    <x-ui.page-header :title="__('formules.title')" :description="__('formules.description')" icon="squares-2x2">
        @if ($canManage)
            <x-slot:actions>
                <x-ui.button icon="plus" wire:click="create">{{ __('formules.new') }}</x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    <x-ui.table :paginator="$this->formules">
        <x-slot:toolbar>
            <div class="w-full sm:w-72">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('formules.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="flex w-full items-center gap-2 sm:ml-auto sm:w-auto">
                <label for="unite" class="shrink-0 text-sm text-ink-muted dark:text-slate-400">{{ __('formules.display_per') }}</label>
                <div class="w-40">
                    <x-ui.select id="unite" wire:model.live="unite">
                        @foreach ($periodes as $p)
                            <option value="{{ $p->value }}">{{ $p->label() }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
            </div>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th sort="nom" :field="$sortField" :direction="$sortDirection">{{ __('formules.labels.nom') }}</x-ui.th>
            <x-ui.th>{{ __('formules.entered_price') }}</x-ui.th>
            <x-ui.th sort="mensuel" :field="$sortField" :direction="$sortDirection" align="right">{{ __('formules.price_per', ['unite' => $this->uniteEnum()->label()]) }}</x-ui.th>
            <x-ui.th sort="majoration" :field="$sortField" :direction="$sortDirection" align="right">{{ __('formules.labels.majoration') }}</x-ui.th>
            <x-ui.th>{{ __('formules.labels.reserve_bureau') }}</x-ui.th>
            <x-ui.th align="right">{{ __('formules.active_contracts') }}</x-ui.th>
            @if ($canManage)
                <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
            @endif
        </x-slot:head>

        @forelse ($this->formules as $formule)
            <tr wire:key="formule-{{ $formule->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td>
                    <p class="font-semibold">{{ $formule->nom }}</p>
                    @if ($formule->description)
                        <p class="max-w-xs truncate text-xs text-ink-muted dark:text-slate-400">{{ $formule->description }}</p>
                    @endif
                </x-ui.td>
                <x-ui.td class="whitespace-nowrap text-ink-muted tabular dark:text-slate-400">
                    @money($formule->prix) <span class="text-xs">{{ $formule->periode->suffix() }}</span>
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap font-semibold tabular">
                    @money($formule->prixPar($this->uniteEnum()))
                </x-ui.td>
                <x-ui.td align="right" class="tabular">
                    @if ($formule->majoration > 0)
                        <x-ui.badge color="info" icon="arrow-trending-up">+{{ $formule->majorationLabel() }}</x-ui.badge>
                    @else
                        <span class="text-ink-muted dark:text-slate-500">—</span>
                    @endif
                </x-ui.td>
                <x-ui.td>
                    @if ($formule->reserve_bureau)
                        <x-ui.badge color="primary" icon="building-office-2">{{ __('ui.yes') }}</x-ui.badge>
                    @else
                        <span class="text-ink-muted dark:text-slate-500">{{ __('ui.no') }}</span>
                    @endif
                    @if ($formule->numerisation_incluse)
                        <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ __('formules.scan_included') }}</p>
                    @endif
                    @if ($formule->demi_journees_incluses > 0)
                        <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ trans_choice('formules.half_days', $formule->demi_journees_incluses, ['count' => $formule->demi_journees_incluses]) }}</p>
                    @endif
                </x-ui.td>
                <x-ui.td align="right" class="tabular">{{ $formule->contrats_actifs_count }}</x-ui.td>
                @if ($canManage)
                    <x-ui.td align="right">
                        <x-ui.dropdown width="w-48">
                            <x-slot:trigger>
                                <x-ui.button variant="ghost" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions').' — '.$formule->nom" />
                            </x-slot:trigger>
                            <x-ui.dropdown-item icon="pencil-square" wire:click="edit({{ $formule->id }})">{{ __('ui.edit') }}</x-ui.dropdown-item>
                            <x-ui.dropdown-item icon="trash" tone="danger" wire:click="confirmDelete({{ $formule->id }})">{{ __('ui.delete') }}</x-ui.dropdown-item>
                        </x-ui.dropdown>
                    </x-ui.td>
                @endif
            </tr>
        @empty
            <tr>
                <td colspan="7">
                    <x-ui.empty-state :title="$search !== '' ? __('formules.empty_search') : __('formules.empty_title')" :description="$search !== '' ? null : __('formules.empty_text')" :illustration="$search !== '' ? 'search' : 'desk'">
                        @if ($canManage && $search === '')
                            <x-ui.button icon="plus" wire:click="create">{{ __('formules.new') }}</x-ui.button>
                        @endif
                    </x-ui.empty-state>
                </td>
            </tr>
        @endforelse
    </x-ui.table>

    <p class="mt-3 flex items-start gap-2 text-xs text-ink-muted dark:text-slate-400">
        <x-heroicon-o-information-circle class="size-4 shrink-0" aria-hidden="true" />
        {{ __('formules.billing_hint') }}
    </p>

    @if ($canManage)
    {{-- Tiroir : créer / modifier --}}
    <x-ui.drawer wire:model="showDrawer" :title="$form->formuleId ? __('formules.edit_title') : __('formules.new_title')" :description="__('formules.form_hint')">
        <form id="formule-form" wire:submit="save" class="space-y-5">
            <x-ui.field :label="__('formules.labels.nom')" for="form.nom" required>
                <x-ui.input id="form.nom" wire:model="form.nom" maxlength="80" autocomplete="off" :placeholder="__('formules.placeholders.nom')" />
            </x-ui.field>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field :label="__('formules.labels.prix')" for="form.prix" required>
                    <x-ui.input id="form.prix" wire:model.live.debounce.400ms="form.prix" inputmode="decimal" suffix="TND" placeholder="0,000" />
                </x-ui.field>
                <x-ui.field :label="__('formules.labels.periode')" for="form.periode" required>
                    <x-ui.select id="form.periode" wire:model.live="form.periode">
                        @foreach ($periodes as $p)
                            <option value="{{ $p->value }}">{{ $p->label() }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
            </div>

            <div class="flex items-center justify-between gap-3 rounded-xl bg-primary-50/70 px-4 py-3 text-sm dark:bg-primary-400/10" aria-live="polite">
                <span class="text-primary-900 dark:text-primary-100">{{ __('formules.monthly_equivalent') }}</span>
                <span class="font-semibold tabular text-primary-900 dark:text-primary-100">
                    {{ $form->apercuMensuel() ? \App\Support\Fmt::money($form->apercuMensuel()) : '—' }}
                </span>
            </div>

            <x-ui.field :label="__('formules.labels.majoration')" for="form.majoration" :hint="__('formules.majoration_hint')">
                <x-ui.input id="form.majoration" wire:model="form.majoration" inputmode="decimal" suffix="%" />
            </x-ui.field>

            <x-ui.checkbox id="form.reserve_bureau" wire:model="form.reserve_bureau" :label="__('formules.labels.reserve_bureau')" :description="__('formules.reserve_bureau_hint')" />
            <x-ui.checkbox id="form.numerisation_incluse" wire:model="form.numerisation_incluse" :label="__('formules.labels.numerisation_incluse')" :description="__('formules.numerisation_hint')" />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field :label="__('formules.labels.demi_journees_incluses')" for="form.demi_journees_incluses" :hint="__('formules.demi_journees_hint')" error="form.demi_journees_incluses">
                    <x-ui.input id="form.demi_journees_incluses" type="number" min="0" max="60" wire:model="form.demi_journees_incluses" />
                </x-ui.field>
                <x-ui.field :label="__('formules.labels.caution_mois')" for="form.caution_mois" :hint="__('formules.caution_hint')" error="form.caution_mois">
                    <x-ui.input id="form.caution_mois" type="number" min="0" max="12" wire:model="form.caution_mois" />
                </x-ui.field>
            </div>

            <x-ui.field :label="__('formules.labels.description')" for="form.description">
                <x-ui.textarea id="form.description" wire:model="form.description" rows="2" maxlength="255" />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="formule-form" icon="check" loading="save">{{ __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>

    <x-ui.modal wire:model="showDeleteModal" :title="__('formules.delete_title')" icon="trash" tone="danger">
        <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('formules.delete_text', ['nom' => $this->deleting?->nom]) }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button variant="danger" wire:click="delete" loading="delete">{{ __('ui.delete') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
    @endif
</div>
