<div>
    <x-ui.page-header :title="__('clients.title')" :description="__('clients.description')" icon="users">
        @if ($canManage)
            <x-slot:actions>
                <x-ui.button icon="plus" wire:click="create">{{ __('clients.new') }}</x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    <x-ui.table :paginator="$this->clients">
        <x-slot:toolbar>
            <div class="w-full sm:w-72">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('clients.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-52">
                <x-ui.select wire:model.live="formule" :aria-label="__('contrats.fields.formule_id')">
                    <option value="">{{ __('clients.all_formules') }}</option>
                    @foreach ($this->formules as $f)
                        <option value="{{ $f->id }}">{{ $f->nom }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="w-full sm:w-48">
                <x-ui.select wire:model.live="etat" :aria-label="__('clients.contract_state')">
                    <option value="">{{ __('clients.all_states') }}</option>
                    <option value="en_cours">{{ __('clients.states.en_cours') }}</option>
                    <option value="a_renouveler">{{ __('clients.states.a_renouveler') }}</option>
                    <option value="expire">{{ __('clients.states.expire') }}</option>
                </x-ui.select>
            </div>
            <div wire:loading.delay class="ml-auto text-xs text-ink-muted dark:text-slate-400">{{ __('ui.loading') }}</div>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th sort="raison_sociale" :field="$sortField" :direction="$sortDirection">{{ __('clients.labels.raison_sociale') }}</x-ui.th>
            <x-ui.th sort="compte_comptable" :field="$sortField" :direction="$sortDirection">{{ __('clients.account_short') }}</x-ui.th>
            <x-ui.th>{{ __('contrats.fields.formule_id') }}</x-ui.th>
            <x-ui.th>{{ __('contrats.fields.bureau_id') }}</x-ui.th>
            <x-ui.th align="right">{{ __('contrats.monthly_ht') }}</x-ui.th>
            <x-ui.th>{{ __('contrats.contract') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->clients as $client)
            @php $c = $client->contratCourant; @endphp
            <tr wire:key="client-{{ $client->id }}" class="group cursor-pointer transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2"
                x-on:click="if (! $event.target.closest('a,button')) window.location = @js(route('clients.show', $client))">
                <x-ui.td>
                    <div class="flex items-center gap-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-night-50 text-xs font-bold text-night-700 dark:bg-night-400/15 dark:text-night-200">{{ $client->initials() }}</span>
                        <div class="min-w-0">
                            <a href="{{ route('clients.show', $client) }}" class="block truncate font-semibold hover:text-primary-700 focus-visible:underline dark:hover:text-primary-300">{{ $client->raison_sociale }}</a>
                            <p class="truncate text-xs text-ink-muted dark:text-slate-400">
                                @if ($client->passager)<x-ui.badge class="mr-1">{{ __('salles.passenger') }}</x-ui.badge>@endif
                                {{ $client->contact ?: $client->email }}
                                @if ($client->courriers_a_remettre_count)
                                    <span class="ml-1 inline-flex items-center gap-0.5 text-amber-700 dark:text-amber-300"><x-heroicon-m-envelope class="size-3.5" aria-hidden="true" />{{ $client->courriers_a_remettre_count }}<span class="sr-only"> {{ __('courrier.to_hand_over') }}</span></span>
                                @endif
                            </p>
                        </div>
                    </div>
                </x-ui.td>
                <x-ui.td class="font-mono text-xs tabular">{{ $client->compte_comptable }}</x-ui.td>
                <x-ui.td>{{ $c?->formule->nom ?? '—' }}</x-ui.td>
                <x-ui.td>{{ $c?->bureau->intitule ?? '—' }}</x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular">
                    @if ($c)
                        @money($c->prixMensuelEffectif())
                    @else
                        —
                    @endif
                </x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    @if ($c)
                        <x-ui.badge :color="$c->etat()->color()" dot>{{ $c->etatLabel() }}</x-ui.badge>
                        <p class="mt-0.5 text-xs text-ink-muted dark:text-slate-400">{{ __('contrats.until', ['date' => \App\Support\Fmt::date($c->date_fin)]) }}</p>
                    @else
                        <x-ui.badge>{{ __('contrats.none') }}</x-ui.badge>
                    @endif
                </x-ui.td>
                <x-ui.td align="right">
                    <x-ui.button variant="ghost" size="icon" icon="chevron-right" :href="route('clients.show', $client)" :aria-label="__('clients.open', ['nom' => $client->raison_sociale])" />
                </x-ui.td>
            </tr>
        @empty
            <tr>
                <td colspan="7">
                    @if ($search !== '' || $formule !== '' || $etat !== '')
                        <x-ui.empty-state :title="__('clients.empty_search')" illustration="search" />
                    @else
                        <x-ui.empty-state :title="__('clients.empty_title')" :description="__('clients.empty_text')">
                            @if ($canManage)
                                <x-ui.button icon="plus" wire:click="create">{{ __('clients.new') }}</x-ui.button>
                            @endif
                        </x-ui.empty-state>
                    @endif
                </td>
            </tr>
        @endforelse
    </x-ui.table>

    @if ($canManage)
        <x-ui.drawer wire:model="showDrawer" :title="__('clients.new_title')" :description="__('clients.new_hint')" width="max-w-2xl">
            <form id="client-form" wire:submit="save" class="space-y-8">
                @if ($prospectId)
                    <p class="flex items-start gap-2 rounded-xl bg-primary-50 px-4 py-3 text-sm text-primary-900 dark:bg-primary-400/10 dark:text-primary-100">
                        <x-heroicon-o-user-plus class="mt-0.5 size-5 shrink-0" aria-hidden="true" />{{ __('prospects.conversion_hint') }}
                    </p>
                @endif
                <section>
                    <h3 class="mb-4 flex items-center gap-2 text-sm font-semibold tracking-wide text-ink-muted uppercase dark:text-slate-400">
                        <span class="flex size-6 items-center justify-center rounded-full bg-primary-100 text-xs text-primary-800 dark:bg-primary-400/15 dark:text-primary-200">1</span>{{ __('clients.section_identity') }}
                    </h3>
                    @include('livewire.clients.partials.client-fields', ['creating' => true])
                </section>
                <section>
                    <h3 class="mb-4 flex items-center gap-2 text-sm font-semibold tracking-wide text-ink-muted uppercase dark:text-slate-400">
                        <span class="flex size-6 items-center justify-center rounded-full bg-primary-100 text-xs text-primary-800 dark:bg-primary-400/15 dark:text-primary-200">2</span>{{ __('clients.section_contract') }}
                    </h3>
                    @if ($this->formules->isEmpty())
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-400/20 dark:bg-amber-400/10 dark:text-amber-100">
                            {{ __('clients.no_formule') }}
                            @can('create', \App\Models\Formule::class)
                                <a href="{{ route('formules.index') }}" class="font-semibold underline">{{ __('clients.create_formule') }}</a>
                            @endcan
                        </div>
                    @else
                        @include('livewire.clients.partials.contrat-fields', ['formules' => $this->formules, 'bureauxLibres' => $this->bureauxLibres, 'contrat' => $contrat])
                        @if ($canBill)
                            @include('livewire.factures.partials.facturer-maintenant', ['mois' => $this->moisContrat, 'model' => 'facturerMaintenant', 'jusqua' => 'facturerJusqua', 'actif' => $facturerMaintenant])
                        @endif
                    @endif
                </section>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="client-form" icon="check" loading="save" :disabled="$this->formules->isEmpty()">{{ __('clients.create') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endif
</div>
