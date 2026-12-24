{{-- Fenêtres de résiliation et de refus d'une demande (trait WithResiliation). --}}
<x-ui.modal wire:model="showResiliationModal" :title="__('resiliations.title')" icon="arrow-right-start-on-rectangle" width="max-w-xl">
    @if ($c = $this->resiliant)
        <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('resiliations.intro', ['formule' => $c->formule->nom, 'client' => $c->client->raison_sociale, 'du' => \App\Support\Fmt::date($c->date_debut), 'au' => \App\Support\Fmt::date($c->date_fin)]) }}</p>
        @if ($c->resiliationDemandee())
            <p class="mt-3 rounded-lg bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-400/10 dark:text-amber-100">
                {{ __('resiliations.requested_text', ['date' => \App\Support\Fmt::date($c->resiliation_souhaitee), 'demande' => \App\Support\Fmt::date($c->resiliation_demandee_le)]) }}
            </p>
        @endif
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <x-ui.field :label="__('resiliations.demande_le')" for="res-demande" error="resDemandeLe" required>
                <x-ui.input id="res-demande" type="date" wire:model.live="resDemandeLe" />
            </x-ui.field>
            <x-ui.field :label="__('resiliations.sortie')" for="res-sortie" error="resSortie" required>
                <x-ui.input id="res-sortie" type="date" wire:model.live="resSortie" min="{{ $c->date_debut->toDateString() }}" max="{{ $c->date_fin->toDateString() }}" />
            </x-ui.field>
        </div>
        @if ($p = $this->resiliationApercu)
            <p class="mt-2 text-xs text-ink-muted dark:text-slate-400">{{ __('resiliations.sortie_hint', ['date' => \App\Support\Fmt::date($p['au_plus_tot']), 'preavis' => config('citywork.preavis_mois')]) }}</p>
            @if ($p['anticipee'])
                <p class="mt-2 rounded-lg bg-amber-50 p-2.5 text-xs text-amber-900 dark:bg-amber-400/10 dark:text-amber-100">{{ __('resiliations.sortie_early', ['date' => \App\Support\Fmt::date($p['au_plus_tot'])]) }}</p>
            @endif
        @endif
        <x-ui.field class="mt-4" :label="__('resiliations.motif')" for="res-motif" error="resMotif">
            <x-ui.input id="res-motif" wire:model="resMotif" maxlength="255" :placeholder="__('resiliations.motif_placeholder')" />
        </x-ui.field>
        @if ($p)
            <div class="mt-4 rounded-xl border border-slate-200 p-4 text-sm dark:border-white/10">
                <p class="font-semibold">{{ __('resiliations.effects_title') }}</p>
                <ul class="mt-2 space-y-1.5 text-ink-muted dark:text-slate-300">
                    @forelse ($p['effets'] as $e)
                        <li class="flex gap-2"><x-heroicon-m-chevron-right class="mt-0.5 size-4 shrink-0 text-primary-600" aria-hidden="true" />
                            {{ $e['action'] === 'annuler'
                                ? __('resiliations.effect_cancel', ['numero' => $e['facture']->numero])
                                : __('resiliations.effect_credit', ['numero' => $e['facture']->numero, 'montant' => $e['credit_ht']->format()]) }}</li>
                    @empty
                        <li>{{ __('resiliations.effects_none') }}</li>
                    @endforelse
                    @if ($p['depot']->isPositive())
                        <li class="flex gap-2"><x-heroicon-m-shield-check class="mt-0.5 size-4 shrink-0 text-primary-600" aria-hidden="true" />{{ __('resiliations.deposit_note', ['montant' => $p['depot']->format()]) }}</li>
                    @endif
                </ul>
            </div>
        @endif
    @endif
    <x-slot:footer>
        <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
        <x-ui.button variant="danger" icon="arrow-right-start-on-rectangle" wire:click="resilier" loading="resilier">{{ __('resiliations.confirm') }}</x-ui.button>
    </x-slot:footer>
</x-ui.modal>

<x-ui.modal wire:model="showRefusModal" :title="__('resiliations.refuse_title')" icon="x-circle" width="max-w-lg">
    <x-ui.field :label="__('resiliations.refuse_reason')" for="res-refus" error="resRefus" required>
        <x-ui.textarea id="res-refus" wire:model="resRefus" rows="3" maxlength="255" />
    </x-ui.field>
    <x-slot:footer>
        <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
        <x-ui.button variant="danger" icon="x-circle" wire:click="refuserResiliation" loading="refuserResiliation">{{ __('resiliations.refuse') }}</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
