{{-- Fenêtre de confirmation du renouvellement (trait WithRenouvellement). --}}
<x-ui.modal wire:model="showRenewModal" :title="__('contrats.renew_title')" icon="arrow-path" width="max-w-lg">
    @if ($this->renewing && $this->renewPreview)
        @php $r = $this->renewing; $p = $this->renewPreview; @endphp
        <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('contrats.renew_text', ['client' => $r->client->raison_sociale]) }}</p>
        <dl class="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-white/8 dark:border-white/10">
            <div class="flex justify-between gap-4 px-4 py-2.5">
                <dt class="text-ink-muted dark:text-slate-400">{{ __('contrats.new_period') }}</dt>
                <dd class="font-semibold">{{ __('contrats.period', ['du' => \App\Support\Fmt::date($p['debut']), 'au' => \App\Support\Fmt::date($p['fin'])]) }}</dd>
            </div>
            <div class="flex justify-between gap-4 px-4 py-2.5">
                <dt class="text-ink-muted dark:text-slate-400">{{ __('contrats.monthly_ht') }}</dt>
                <dd class="text-right">
                    @if ($r->formule->majoration > 0)
                        <span class="text-ink-muted line-through tabular dark:text-slate-500">@money($r->prixMensuelEffectif())</span>
                    @endif
                    <span class="font-semibold tabular">@money($p['prix_effectif'])</span>
                    @if ($r->formule->majoration > 0)
                        <span class="block text-xs text-primary-700 dark:text-primary-300">{{ __('contrats.renew_increase', ['taux' => $r->formule->majorationLabel()]) }}</span>
                    @endif
                </dd>
            </div>
            <div class="flex justify-between gap-4 px-4 py-2.5">
                <dt class="text-ink-muted dark:text-slate-400">{{ __('contrats.fields.bureau_id') }}</dt>
                <dd class="font-semibold">{{ $r->bureau ? __('contrats.renew_same_bureau', ['bureau' => $r->bureau->intitule]) : __('contrats.no_bureau') }}</dd>
            </div>
        </dl>
        <p class="mt-3 text-xs text-ink-muted dark:text-slate-400">{{ __('contrats.renew_invoices_hint') }}</p>
        @can('create', \App\Models\Facture::class)
            @include('livewire.factures.partials.facturer-maintenant', ['mois' => $this->renewMois(), 'model' => 'renewFacturer', 'jusqua' => 'renewJusqua', 'actif' => $renewFacturer])
        @endcan
    @endif
    <x-slot:footer>
        <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
        <x-ui.button icon="arrow-path" wire:click="renew" loading="renew">{{ __('contrats.renew') }}</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
