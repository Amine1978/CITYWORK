@php $ind = $this->indicateurs; @endphp
<div>
    <x-ui.page-header :title="__('tresorerie.retenues.title')" :description="__('tresorerie.retenues.description')" icon="receipt-percent" />

    <div class="mb-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <x-ui.stat :label="__('tresorerie.retenues.kpi.pending')" :value="$ind['montant']->format()" icon="inbox-stack" :tone="$ind['nombre'] > 0 ? 'amber' : 'success'"
            :hint="trans_choice('tresorerie.retenues.kpi.pending_hint', $ind['nombre'], ['count' => $ind['nombre']])" />
        <x-ui.stat :label="__('tresorerie.retenues.kpi.year', ['annee' => today()->year])" :value="$ind['annee']->format()" icon="receipt-percent" tone="night"
            :hint="trans_choice('tresorerie.retenues.kpi.year_hint', $ind['annee_nombre'], ['count' => $ind['annee_nombre']])" />
    </div>

    <x-ui.table :paginator="$this->retenues">
        <x-slot:toolbar>
            <div class="w-full sm:w-64">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('tresorerie.retenues.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-52">
                <x-ui.select wire:model.live="etat" :aria-label="__('tresorerie.effects.state')">
                    <option value="a_recevoir">{{ __('tresorerie.retenues.states.a_recevoir') }}</option>
                    <option value="recus">{{ __('tresorerie.retenues.states.recus') }}</option>
                    <option value="toutes">{{ __('tresorerie.retenues.states.toutes') }}</option>
                </x-ui.select>
            </div>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th>{{ __('tresorerie.columns.date') }}</x-ui.th>
            <x-ui.th>{{ __('tresorerie.columns.facture_client') }}</x-ui.th>
            <x-ui.th class="hidden md:table-cell">{{ __('factures.retenue.rate') }}</x-ui.th>
            <x-ui.th>{{ __('tresorerie.retenues.certificate') }}</x-ui.th>
            <x-ui.th align="right">{{ __('tresorerie.columns.montant') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->retenues as $r)
            <tr wire:key="rs-{{ $r->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td class="whitespace-nowrap tabular">@date($r->date)</x-ui.td>
                <x-ui.td class="min-w-40">
                    <a href="{{ route('factures.show', $r->facture_id) }}" class="font-mono text-sm font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $r->facture->numero }}</a>
                    <p class="text-xs text-ink-muted dark:text-slate-400">{{ $r->facture->client->raison_sociale }}</p>
                </x-ui.td>
                <x-ui.td class="hidden whitespace-nowrap md:table-cell">{{ $r->tauxRetenueLabel() ?? __('factures.retenue.free') }}</x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    @if ($r->certificat_recu_le)
                        <x-ui.badge color="success" dot>{{ __('tresorerie.retenues.received_on', ['date' => \App\Support\Fmt::date($r->certificat_recu_le)]) }}</x-ui.badge>
                    @else
                        <x-ui.badge color="warning" dot>{{ __('factures.retenue.certificat_a_recevoir') }}</x-ui.badge>
                    @endif
                    @if ($r->numero)<p class="mt-1 font-mono text-xs text-ink-muted dark:text-slate-400">{{ __('factures.payment.numero_short', ['numero' => $r->numero]) }}</p>@endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">{{ $r->montant->format() }}</x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    @if ($canReceive && ! $r->certificat_recu_le)
                        <x-ui.button variant="soft" size="sm" icon="check-badge" wire:click="ouvrirRecu({{ $r->id }})" :title="__('factures.retenue.certificat_recu')">
                            <span class="max-xl:sr-only">{{ __('factures.retenue.certificat_recu') }}</span>
                        </x-ui.button>
                    @endif
                </x-ui.td>
            </tr>
        @empty
            <tr>
                <td colspan="6">
                    <x-ui.empty-state :title="__('tresorerie.retenues.empty_title')" :description="$search === '' ? __('tresorerie.retenues.empty_text') : null"
                        :illustration="$search !== '' ? 'search' : 'invoice'" />
                </td>
            </tr>
        @endforelse
    </x-ui.table>

    @if ($canReceive)
        <x-ui.modal wire:model="showRecu" :title="__('factures.retenue.certificat_recu')" icon="check-badge" tone="primary">
            @if ($rs = $this->aRecevoir)
                <dl class="mb-5 grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl bg-slate-50 p-4 text-sm dark:bg-white/4">
                    <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('factures.retenue.rate') }}</dt><dd class="font-semibold">{{ $rs->tauxRetenueLabel() ?? __('factures.retenue.free') }}</dd></div>
                    <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('tresorerie.columns.montant') }}</dt><dd class="tabular font-semibold">{{ $rs->montant->format() }}</dd></div>
                    <div class="col-span-2"><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('tresorerie.columns.facture_client') }}</dt><dd>{{ $rs->facture->numero }} · {{ $rs->facture->client->raison_sociale }}</dd></div>
                </dl>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('factures.retenue.certificat')" for="rs-numero" error="numero" required>
                        <x-ui.input id="rs-numero" wire:model="numero" maxlength="30" class="font-mono" />
                    </x-ui.field>
                    <x-ui.field :label="__('tresorerie.retenues.recu_le')" for="rs-recu-le" error="recuLe" required>
                        <x-ui.input id="rs-recu-le" type="date" wire:model="recuLe" :min="$rs->date->toDateString()" :max="today()->toDateString()" />
                    </x-ui.field>
                </div>
            @endif
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="check" wire:click="marquerRecu" loading="marquerRecu">{{ __('factures.retenue.certificat_recu') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
