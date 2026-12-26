<div>
    <x-ui.page-header :title="__('contrats.title')" :description="__('contrats.description')" icon="document-text" />

    {{-- Onglets de vue avec compteurs --}}
    <div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
        @foreach ([
            ['en_cours', 'check-badge', 'primary'],
            ['a_renouveler', 'clock', 'amber'],
            ['expires', 'exclamation-triangle', 'danger'],
            ['a_venir', 'calendar-days', 'night'],
            ['resiliations', 'arrow-right-start-on-rectangle', 'amber'],
        ] as [$key, $icon, $tone])
            <button type="button" wire:click="$set('vue', '{{ $key }}')" aria-pressed="{{ $vue === $key ? 'true' : 'false' }}"
                @class([
                    'card flex items-center gap-3 p-4 text-left transition duration-150 hover:-translate-y-0.5 hover:shadow-[var(--shadow-lift)]',
                    'ring-2 ring-primary-500 dark:ring-primary-400' => $vue === $key,
                ])>
                <span @class([
                    'flex size-10 shrink-0 items-center justify-center rounded-xl',
                    'bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300' => $tone === 'primary',
                    'bg-amber-50 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300' => $tone === 'amber',
                    'bg-red-50 text-red-700 dark:bg-red-400/10 dark:text-red-300' => $tone === 'danger',
                    'bg-night-50 text-night-700 dark:bg-night-400/15 dark:text-night-200' => $tone === 'night',
                ])>
                    <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-5" aria-hidden="true" />
                </span>
                <span>
                    <span class="block font-display text-2xl leading-none font-bold tabular">{{ $this->compteurs[$key] }}</span>
                    <span class="mt-1 block text-xs text-ink-muted dark:text-slate-400">{{ __('contrats.views.'.$key) }}</span>
                </span>
            </button>
        @endforeach
    </div>

    <x-ui.table :paginator="$this->contrats">
        <x-slot:toolbar>
            <div class="w-full sm:w-72">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('contrats.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-52">
                <x-ui.select wire:model.live="formule" :aria-label="__('contrats.fields.formule_id')">
                    <option value="">{{ __('clients.all_formules') }}</option>
                    @foreach ($this->formules as $f)
                        <option value="{{ $f->id }}">{{ $f->nom }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="w-full sm:w-52">
                <x-ui.select wire:model.live="vue" :aria-label="__('contrats.view')">
                    @foreach (\App\Livewire\Contrats\ContratIndex::VUES as $v)
                        <option value="{{ $v }}">{{ __('contrats.views.'.$v) }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div wire:loading.delay class="ml-auto text-xs text-ink-muted dark:text-slate-400">{{ __('ui.loading') }}</div>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th sort="client" :field="$sortField" :direction="$sortDirection">{{ __('contrats.client') }}</x-ui.th>
            <x-ui.th>{{ __('contrats.fields.formule_id') }}</x-ui.th>
            <x-ui.th>{{ __('contrats.fields.bureau_id') }}</x-ui.th>
            <x-ui.th align="right">{{ __('contrats.monthly_ht') }}</x-ui.th>
            <x-ui.th sort="date_debut" :field="$sortField" :direction="$sortDirection">{{ __('contrats.fields.date_debut') }}</x-ui.th>
            <x-ui.th sort="date_fin" :field="$sortField" :direction="$sortDirection">{{ __('contrats.fields.date_fin') }}</x-ui.th>
            <x-ui.th>{{ __('contrats.state') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->contrats as $contrat)
            <tr wire:key="contrat-{{ $contrat->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td>
                    <a href="{{ route('clients.show', $contrat->client_id) }}" class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $contrat->client->raison_sociale }}</a>
                    <p class="font-mono text-xs text-ink-muted dark:text-slate-400">{{ $contrat->client->compte_comptable }}</p>
                </x-ui.td>
                <x-ui.td>{{ $contrat->formule->nom }}</x-ui.td>
                <x-ui.td>{{ $contrat->bureau->intitule ?? '—' }}</x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular">
                    @money($contrat->prixMensuelEffectif())
                    @if ($contrat->aUnPrixNegocie())<span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('contrats.negotiated') }}</span>@endif
                </x-ui.td>
                <x-ui.td class="whitespace-nowrap tabular">@date($contrat->date_debut)</x-ui.td>
                <x-ui.td class="whitespace-nowrap tabular">@date($contrat->date_fin)</x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    <x-ui.badge :color="$contrat->etat()->color()" dot>{{ $contrat->etatLabel() }}</x-ui.badge>
                    @if ($contrat->resiliationDemandee())<span class="mt-1 block"><x-ui.badge color="warning">{{ __('resiliations.badge_requested') }} · @date($contrat->resiliation_souhaitee)</x-ui.badge></span>@endif
                    @if ($contrat->derniereSignature)<span class="mt-1 block">@include('livewire.contrats.partials.signature-badge', ['contrat' => $contrat])</span>@endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    <div class="inline-flex items-center gap-1">
                    @include('livewire.contrats.partials.documents-menu', ['contrat' => $contrat, 'compact' => true])
                    @if ($canBill && $contrat->date_fin->gte(today()->startOfMonth()))
                        <x-ui.button variant="ghost" size="sm" icon="calendar-days" wire:click="confirmAvance({{ $contrat->id }})" :title="__('factures.avance.button')" :aria-label="__('factures.avance.button')" />
                    @endif
                    @can('resilier', $contrat)
                        @if ($contrat->resiliationDemandee())
                            <x-ui.button variant="ghost" size="sm" icon="x-circle" wire:click="confirmRefus({{ $contrat->id }})" :title="__('resiliations.refuse')" :aria-label="__('resiliations.refuse')" />
                            <x-ui.button variant="accent" size="sm" icon="arrow-right-start-on-rectangle" wire:click="confirmResilier({{ $contrat->id }})">{{ __('resiliations.validate') }}</x-ui.button>
                        @else
                            <x-ui.button variant="ghost" size="sm" icon="arrow-right-start-on-rectangle" wire:click="confirmResilier({{ $contrat->id }})" :title="__('resiliations.action')" :aria-label="__('resiliations.action')" />
                        @endif
                    @endcan
                    @can('create', [\App\Models\Avenant::class, $contrat])
                        <x-ui.button variant="ghost" size="sm" icon="document-plus" :href="route('clients.show', $contrat->client_id).'#avenants'" :title="__('avenants.new')" :aria-label="__('avenants.new')" />
                    @endcan
                    @can('renew', $contrat)
                        <x-ui.button :variant="in_array($contrat->etat(), [\App\Enums\EtatContrat::BientotExpire, \App\Enums\EtatContrat::Expire], true) ? 'primary' : 'soft'" size="sm" icon="arrow-path" wire:click="confirmRenew({{ $contrat->id }})">
                            {{ __('contrats.renew_short') }}@if ($contrat->formule->majoration > 0) <span class="opacity-80">+{{ $contrat->formule->majorationLabel() }}</span>@endif
                        </x-ui.button>
                    @endcan
                    </div>
                </x-ui.td>
            </tr>
        @empty
            <tr>
                <td colspan="8">
                    <x-ui.empty-state :title="__('contrats.empty_title')" :description="__('contrats.empty_text')" illustration="search" />
                </td>
            </tr>
        @endforelse
    </x-ui.table>

    @include('livewire.contrats.partials.renew-modal')
    @include('livewire.contrats.partials.resiliation-modal')
    @if ($canBill)
        @include('livewire.factures.partials.avance-modal')
    @endif
    @include('livewire.contrats.partials.signature-modal')
</div>
