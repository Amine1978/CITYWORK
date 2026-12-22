@php $ind = $this->indicateurs; @endphp
<div>
    <x-ui.page-header :title="__('tresorerie.effects.title')" :description="__('tresorerie.effects.description', ['jours' => $delai])" icon="credit-card">
        @if ($canExport)
            <x-slot:actions>
                <x-ui.button variant="secondary" icon="arrow-down-tray" wire:click="export" loading="export">{{ __('tresorerie.effects.export') }}</x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    <div class="mb-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat :label="__('tresorerie.effects.kpi.total')" :value="$ind['montant']->format()" icon="inbox-stack" tone="amber"
            :hint="trans_choice('tresorerie.effects.kpi.total_hint', $ind['nombre'], ['count' => $ind['nombre']])" />
        <x-ui.stat :label="__('tresorerie.effects.kpi.late')" :value="$ind['montant_retard']->format()" icon="exclamation-triangle" :tone="$ind['retard'] > 0 ? 'danger' : 'success'"
            :hint="trans_choice('tresorerie.effects.kpi.late_hint', $ind['retard'], ['count' => $ind['retard']])" />
        <x-ui.stat :label="__('tresorerie.effects.kpi.cheques')" :value="$ind['cheques']" icon="pencil-square" tone="night"
            :hint="__('tresorerie.effects.kpi.cheques_hint', ['jours' => $delai])" />
        <x-ui.stat :label="__('tresorerie.effects.kpi.traites')" :value="$ind['traites']" icon="document-text" tone="primary"
            :hint="__('tresorerie.effects.kpi.traites_hint')" />
    </div>

    <x-ui.table :paginator="$this->effets">
        <x-slot:toolbar>
            <div class="w-full sm:w-64">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('tresorerie.effects.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-48">
                <x-ui.select wire:model.live="type" :aria-label="__('tresorerie.columns.type')">
                    <option value="">{{ __('tresorerie.effects.all_types') }}</option>
                    <option value="cheque">{{ __('factures.modes.cheque') }}</option>
                    <option value="traite">{{ __('factures.modes.traite') }}</option>
                </x-ui.select>
            </div>
            <div class="w-full sm:w-44">
                <x-ui.select wire:model.live="etat" :aria-label="__('tresorerie.effects.state')">
                    <option value="">{{ __('tresorerie.effects.states.tous') }}</option>
                    <option value="retard">{{ __('tresorerie.effects.states.retard') }}</option>
                    <option value="a_venir">{{ __('tresorerie.effects.states.a_venir') }}</option>
                </x-ui.select>
            </div>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th>{{ __('tresorerie.columns.type') }}</x-ui.th>
            <x-ui.th>{{ __('tresorerie.columns.facture_client') }}</x-ui.th>
            <x-ui.th class="hidden lg:table-cell">{{ __('tresorerie.columns.recu_le') }}</x-ui.th>
            <x-ui.th>{{ __('tresorerie.columns.a_encaisser_le') }}</x-ui.th>
            <x-ui.th align="right">{{ __('tresorerie.columns.montant') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->effets as $r)
            @php $retard = $r->joursRetardEncaissement($delai, $today); @endphp
            <tr wire:key="effet-{{ $r->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td class="whitespace-nowrap">
                    <span class="inline-flex items-center gap-1.5 font-medium"><x-dynamic-component :component="'heroicon-o-'.$r->mode->icon()" class="size-4.5 text-slate-400" aria-hidden="true" />{{ $r->mode->label() }}</span>
                    <p class="font-mono text-xs text-ink-muted dark:text-slate-400">{{ __('factures.payment.numero_short', ['numero' => $r->numero]) }}@if ($r->banque) · {{ $r->banque }}@endif</p>
                </x-ui.td>
                <x-ui.td class="min-w-40">
                    <a href="{{ route('factures.show', $r->facture_id) }}" class="font-mono text-sm font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $r->facture->numero }}</a>
                    <p class="text-xs text-ink-muted dark:text-slate-400">{{ $r->facture->client->raison_sociale }}</p>
                </x-ui.td>
                <x-ui.td class="hidden whitespace-nowrap tabular lg:table-cell">@date($r->date)</x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    <span class="tabular">@date($r->limiteEncaissement($delai))</span>
                    <div class="mt-1">
                        @if ($retard > 0)
                            <x-ui.badge color="danger" dot>{{ trans_choice('tresorerie.effects.late_days', $retard, ['count' => $retard]) }}</x-ui.badge>
                        @else
                            <x-ui.badge color="warning" dot>{{ __('tresorerie.to_cash') }}</x-ui.badge>
                        @endif
                    </div>
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">{{ $r->montant->format() }}</x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    @if ($canCash)
                        <x-ui.button variant="soft" size="sm" icon="check-badge" wire:click="ouvrirEncaissement({{ $r->id }})" :title="__('tresorerie.effects.mark_cashed')">
                            <span class="max-xl:sr-only">{{ __('tresorerie.effects.mark_cashed') }}</span>
                        </x-ui.button>
                    @endif
                </x-ui.td>
            </tr>
        @empty
            <tr>
                <td colspan="6">
                    <x-ui.empty-state :title="$etat === '' && $type === '' && $search === '' ? __('tresorerie.effects.empty_title') : __('tresorerie.effects.empty_search')"
                        :description="$etat === '' && $type === '' && $search === '' ? __('tresorerie.effects.empty_text') : null"
                        :illustration="$search !== '' ? 'search' : 'invoice'" />
                </td>
            </tr>
        @endforelse
    </x-ui.table>

    @if ($canCash)
        <x-ui.modal wire:model="showEncaisser" :title="__('tresorerie.effects.mark_cashed')" icon="check-badge" tone="primary">
            @if ($effet = $this->aEncaisser)
                <dl class="mb-5 grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl bg-slate-50 p-4 text-sm dark:bg-white/4">
                    <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ $effet->mode->label() }}</dt><dd class="font-mono font-semibold">{{ $effet->numero }}</dd></div>
                    <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('tresorerie.columns.montant') }}</dt><dd class="tabular font-semibold">{{ $effet->montant->format() }}</dd></div>
                    <div class="col-span-2"><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('tresorerie.columns.facture_client') }}</dt><dd>{{ $effet->facture->numero }} · {{ $effet->facture->client->raison_sociale }}</dd></div>
                </dl>
                <x-ui.field :label="__('tresorerie.effects.cashed_on')" for="encaisse-le" error="encaisseLe" required :hint="__('tresorerie.effects.cashed_hint')">
                    <x-ui.input id="encaisse-le" type="date" wire:model="encaisseLe" :min="$effet->date->toDateString()" :max="today()->toDateString()" />
                </x-ui.field>
            @endif
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="check" wire:click="encaisser" loading="encaisser">{{ __('tresorerie.effects.confirm_cashed') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
