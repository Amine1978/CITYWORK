{{-- Carte « Dépôt de garantie » de la fiche client. --}}
@php
    $d = $this->depot;
    $a = $this->apercu;
    $trop = $a['total_trop_percus'];
@endphp
<div>
    @if ($d || $trop->isPositive())
        <x-ui.card :title="__('depots.title')">
            <x-slot:actions>
                @if ($d)
                    <x-ui.badge :color="match ($d->statut) { 'solde' => 'neutral', 'encaisse' => 'success', default => 'warning' }" dot>{{ __('depots.statuts.'.$d->statut) }}</x-ui.badge>
                @endif
            </x-slot:actions>
            @if ($d)
                <dl class="grid grid-cols-3 gap-3 text-sm">
                    <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('depots.requested') }}</dt><dd class="mt-0.5 font-semibold tabular">@money($d->montant)</dd></div>
                    <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('depots.cashed') }}</dt><dd class="mt-0.5 font-semibold tabular">@money($d->encaisse())</dd></div>
                    <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('depots.held') }}</dt><dd class="mt-0.5 font-semibold tabular text-primary-700 dark:text-primary-300">@money($d->solde())</dd></div>
                </dl>
                @if ($d->mouvements->isNotEmpty())
                    <ul class="mt-4 divide-y divide-slate-100 text-sm dark:divide-white/6">
                        @foreach ($d->mouvements as $m)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span class="min-w-0">
                                    <span class="block truncate">{{ __('depots.types.'.$m->type, ['facture' => $m->facture?->numero ?? '—']) }}</span>
                                    <span class="text-xs text-ink-muted dark:text-slate-400">{{ \App\Support\Fmt::date($m->date) }}@if ($m->mode && ! $m->mode->estCaution()) · {{ $m->mode->label() }}@endif @if ($m->numero) · {{ __('factures.payment.numero_short', ['numero' => $m->numero]) }}@endif</span>
                                </span>
                                <span class="flex items-center gap-1">
                                    <span @class(['tabular font-medium', 'text-emerald-700 dark:text-emerald-300' => $m->type === 'encaissement'])>{{ $m->type === 'encaissement' ? '+' : '−' }} @money($m->montant)</span>
                                    @if ($m->type === 'encaissement')
                                        @can('update', $d)
                                            <x-ui.button variant="ghost" size="sm" icon="trash" wire:click="supprimerEncaissement({{ $m->id }})" wire:confirm="{{ __('depots.delete_cash') }} ?" :aria-label="__('depots.delete_cash')" />
                                        @endcan
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endif
            @if ($trop->isPositive())
                <p class="mt-3 rounded-lg bg-amber-50 p-2.5 text-xs text-amber-900 dark:bg-amber-400/10 dark:text-amber-100">{{ __('depots.trop_percu') }} : <strong class="tabular">@money($trop)</strong></p>
            @endif

            @if (! $d?->estSolde())
                <div class="mt-4 flex flex-wrap gap-2">
                    @if ($d)
                        @can('update', $d)
                            <x-ui.button variant="ghost" size="sm" icon="pencil-square" wire:click="editMontant">{{ __('depots.edit_amount') }}</x-ui.button>
                            @if ($d->resteAEncaisser()->isPositive())
                                <x-ui.button variant="soft" size="sm" icon="banknotes" wire:click="openEncaisser">{{ __('depots.cash') }}</x-ui.button>
                            @endif
                        @endcan
                    @endif
                    @if ($a['soldable'] && ($d ? auth()->user()->can('solder', $d) : auth()->user()->can('create', \App\Models\Facture::class)))
                        <x-ui.button size="sm" icon="arrow-uturn-left" wire:click="openSolder">{{ __('depots.settle') }}</x-ui.button>
                    @endif
                </div>
            @elseif ($d->solde_le)
                <div class="mt-4">
                    <x-ui.button variant="ghost" size="sm" icon="document-text" :href="route('depots.recu', $d)" target="_blank">{{ __('depots.receipt') }}</x-ui.button>
                </div>
            @endif
        </x-ui.card>
    @endif

    {{-- Montant demandé --}}
    <x-ui.modal wire:model="showMontantModal" :title="__('depots.edit_amount')" icon="shield-check">
        @if ($d?->contrat)
            @php $c = $d->contrat->loadMissing('formule'); @endphp
            @if ($c->formule->caution_mois > 0)
                <p class="mb-3 text-xs text-ink-muted dark:text-slate-400">{{ __('depots.amount_hint', ['mois' => $c->formule->caution_mois, 'prix' => $c->prixMensuelEffectif()->format(), 'montant' => app(\App\Services\DepotsGarantie::class)->montantPropose($c)->format()]) }}</p>
            @endif
        @endif
        <x-ui.field :label="__('depots.amount')" for="dg-montant" error="montant" required>
            <x-ui.input id="dg-montant" wire:model="montant" inputmode="decimal" />
        </x-ui.field>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button icon="check" wire:click="saveMontant" loading="saveMontant">{{ __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Encaissement --}}
    <x-ui.modal wire:model="showEncaisserModal" :title="__('depots.cash_title')" icon="banknotes" width="max-w-lg">
        @include('livewire.clients.partials.depot-mode-fields', ['avecMontant' => true])
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button icon="banknotes" wire:click="encaisser" loading="encaisser">{{ __('depots.cash') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Solde --}}
    <x-ui.modal wire:model="showSolderModal" :title="__('depots.settle_title')" icon="arrow-uturn-left" width="max-w-xl">
        <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('depots.settle_intro') }}</p>
        <dl class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-white/8 dark:border-white/10">
            <div class="flex justify-between gap-4 px-4 py-2"><dt class="text-ink-muted dark:text-slate-400">{{ __('depots.held') }}</dt><dd class="font-semibold tabular">@money($a['detenu'])</dd></div>
            <div class="px-4 py-2">
                <div class="flex justify-between gap-4"><dt class="text-ink-muted dark:text-slate-400">{{ __('depots.unpaid') }}</dt><dd class="font-semibold tabular">@money($a['total_impayes'])</dd></div>
                @foreach ($a['impayes'] as $f)
                    <div class="mt-1 flex justify-between gap-4 text-xs text-ink-muted dark:text-slate-400"><span>{{ $f->numero }} · {{ \App\Support\Fmt::date($f->echeance) }}</span><span class="tabular">@money($f->reste())</span></div>
                @endforeach
            </div>
            @if ($trop->isPositive())
                <div class="flex justify-between gap-4 px-4 py-2"><dt class="text-ink-muted dark:text-slate-400">{{ __('depots.trop_percu') }}</dt><dd class="font-semibold tabular">@money($trop)</dd></div>
            @endif
        </dl>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <x-ui.field :label="__('depots.repair')" for="dg-frais" error="frais" :hint="__('depots.repair_hint')">
                <x-ui.input id="dg-frais" wire:model="frais" inputmode="decimal" placeholder="0,000" />
            </x-ui.field>
            <x-ui.field :label="__('depots.repair_label')" for="dg-frais-des" error="fraisDesignation">
                <x-ui.input id="dg-frais-des" wire:model="fraisDesignation" maxlength="80" :placeholder="__('depots.repair_placeholder')" />
            </x-ui.field>
        </div>
        <p class="mt-4 text-sm font-semibold">{{ __('depots.refund_mode') }}</p>
        @include('livewire.clients.partials.depot-mode-fields', ['avecMontant' => false])
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button icon="arrow-uturn-left" wire:click="solder" loading="solder">{{ __('depots.settle') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
