@php $s = $this->stats; @endphp
<div>
    <x-ui.page-header :title="__('paiements.title')" :description="__('paiements.intro')" icon="globe-alt">
        <x-slot:actions>
            <x-ui.badge :color="! $actif ? 'neutral' : ($prestataire === 'simulation' ? 'warning' : ($pret ? 'success' : 'danger'))" dot>
                {{ $actif ? __('paiements.providers.'.$prestataire) : __('parametres.elfatoora.inactif') }}{{ $actif && $prestataire !== 'simulation' && ! $pret ? ' · '.__('paiements.settings.not_configured') : '' }}
            </x-ui.badge>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-ui.stat :label="__('paiements.stats.encaisse')" :value="$s['encaisse']->format()" icon="banknotes" tone="success" />
        <x-ui.stat :label="__('paiements.stats.frais')" :value="$s['frais']->format()" icon="receipt-percent" tone="primary" />
        <x-ui.stat :label="__('paiements.stats.attente')" :value="$s['attente']" icon="clock" :tone="$s['attente'] > 0 ? 'amber' : 'primary'" />
        <x-ui.stat :label="__('paiements.stats.verifier')" :value="$s['verifier']" icon="exclamation-triangle" :tone="$s['verifier'] > 0 ? 'danger' : 'primary'" />
    </div>

    <x-ui.table :paginator="$this->paiements">
        <x-slot:toolbar>
            <div class="w-full sm:w-72">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('paiements.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-44">
                <x-ui.select wire:model.live="statut" :aria-label="__('paiements.columns.statut')">
                    <option value="">{{ __('paiements.filters.tous') }}</option>
                    @foreach (__('paiements.statuts') as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                </x-ui.select>
            </div>
        </x-slot:toolbar>
        <x-slot:head>
            <x-ui.th>{{ __('paiements.columns.date') }}</x-ui.th>
            <x-ui.th>{{ __('paiements.columns.client') }}</x-ui.th>
            <x-ui.th>{{ __('paiements.columns.document') }}</x-ui.th>
            <x-ui.th>{{ __('paiements.columns.prestataire') }}</x-ui.th>
            <x-ui.th align="right">{{ __('paiements.columns.montant') }}</x-ui.th>
            <x-ui.th>{{ __('paiements.columns.statut') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>
        @forelse ($this->paiements as $p)
            <tr wire:key="pel-{{ $p->id }}" class="align-top">
                <x-ui.td class="whitespace-nowrap tabular">
                    {{ \App\Support\Fmt::dateTime($p->created_at) }}
                    @if ($p->paye_le)<p class="text-xs text-ink-muted dark:text-slate-400">{{ __('paiements.statuts.paye') }} {{ \App\Support\Fmt::dateTime($p->paye_le) }}</p>@endif
                </x-ui.td>
                <x-ui.td class="min-w-44"><a href="{{ route('clients.show', $p->client_id) }}" class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $p->client->raison_sociale }}</a></x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    @if ($p->facture)
                        <a href="{{ route('factures.show', $p->facture_id) }}" class="font-mono text-sm font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $p->facture->numero }}</a>
                    @endif
                    @if ($p->avis)<p class="text-xs text-ink-muted dark:text-slate-400">{{ __('paiements.avis_ref', ['numero' => $p->avis->numero]) }}</p>@endif
                </x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    {{ __('paiements.providers.'.$p->prestataire) }}
                    <p class="max-w-40 truncate font-mono text-xs text-ink-muted dark:text-slate-400" title="{{ $p->reference_prestataire }}">{{ $p->reference_prestataire ?? '—' }}@if ($p->moyen) · {{ $p->moyen }}@endif</p>
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular">
                    <span class="font-semibold">{{ $p->montant->format() }}</span>
                    @if ($p->frais->isPositive())<p class="text-xs text-ink-muted dark:text-slate-400">{{ __('paiements.columns.frais') }} {{ $p->frais->format() }}</p>@endif
                </x-ui.td>
                <x-ui.td>
                    <x-ui.badge :color="['paye' => 'success', 'en_attente' => 'warning', 'echoue' => 'neutral', 'a_verifier' => 'danger'][$p->statut] ?? 'neutral'" dot>{{ __('paiements.statuts.'.$p->statut) }}</x-ui.badge>
                    @if ($p->message)<p class="mt-1 max-w-64 text-xs text-ink-muted dark:text-slate-400">{{ $p->message }}</p>@endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    @if ($peutVerifier && $p->estEnAttente() && $p->reference_prestataire)
                        <x-ui.button variant="ghost" size="sm" icon="arrow-path" wire:click="verifier({{ $p->id }})" loading="verifier">{{ __('paiements.check') }}</x-ui.button>
                    @endif
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="7"><x-ui.empty-state :title="__('paiements.empty')" illustration="invoice" /></td></tr>
        @endforelse
    </x-ui.table>
</div>
