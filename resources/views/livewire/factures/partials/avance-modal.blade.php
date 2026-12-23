{{-- Facturer à l'avance (trait WithFacturationAvance). --}}
<x-ui.modal wire:model="showAvanceModal" :title="__('factures.avance.title', ['client' => $this->avanceContrat?->client->raison_sociale ?? ''])" icon="document-currency-euro" width="max-w-lg">
    @if ($c = $this->avanceContrat)
        <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('factures.avance.text', ['montant' => $c->prixMensuelEffectif()->format()]) }}</p>
        <form id="avance-form" wire:submit="facturerAvance" class="mt-4 space-y-4">
            @if ($this->avanceContrats->count() > 1)
                <x-ui.field :label="__('factures.avance.contrat')" for="avance-contrat">
                    <x-ui.select id="avance-contrat" wire:model.live="avanceContratId">
                        @foreach ($this->avanceContrats as $ct)
                            <option value="{{ $ct->id }}">{{ __('factures.avance.contrat_option', ['formule' => $ct->formule->nom, 'du' => \App\Support\Fmt::date($ct->date_debut), 'au' => \App\Support\Fmt::date($ct->date_fin)]) }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
            @else
                <p class="text-sm font-medium">{{ __('factures.avance.contrat_option', ['formule' => $c->formule->nom, 'du' => \App\Support\Fmt::date($c->date_debut), 'au' => \App\Support\Fmt::date($c->date_fin)]) }}</p>
            @endif

            @if ($this->avanceMoisDisponibles === [])
                <p class="rounded-xl bg-sky-50 p-3 text-sm text-sky-800 dark:bg-sky-500/10 dark:text-sky-200">{{ __('factures.avance.none') }}</p>
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('factures.avance.from')" for="avance-du" error="avanceDu" required>
                        <x-ui.select id="avance-du" wire:model.live="avanceDu">
                            @foreach ($this->avanceMoisDisponibles as $m)
                                <option value="{{ $m }}">{{ \App\Support\Fmt::mois($m) }}</option>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>
                    <x-ui.field :label="__('factures.avance.to')" for="avance-au" error="avanceAu" required>
                        <x-ui.select id="avance-au" wire:model.live="avanceAu">
                            @foreach ($this->avanceMoisDisponibles as $m)
                                @if ($m >= $avanceDu)
                                    <option value="{{ $m }}">{{ \App\Support\Fmt::mois($m) }}</option>
                                @endif
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>
                </div>
                @if ($a = $this->avanceApercu)
                    <dl class="space-y-1 rounded-xl bg-slate-50 p-3 text-sm tabular dark:bg-white/3">
                        <div class="flex justify-between"><dt>{{ trans_choice('factures.avance.summary', count($a['mois']), ['count' => count($a['mois'])]) }} × {{ $c->prixMensuelEffectif()->format() }}</dt><dd>{{ $a['ht']->format() }} HT</dd></div>
                        <div class="flex justify-between"><dt>{{ __('factures.doc.total_ttc') }}</dt><dd>{{ $a['totaux']->ttc()->format() }}</dd></div>
                        <div class="flex justify-between"><dt>{{ __('factures.doc.timbre') }}</dt><dd>{{ $a['totaux']->timbre->format() }}</dd></div>
                        <div class="flex justify-between font-semibold"><dt>{{ __('factures.doc.net') }}</dt><dd>{{ $a['totaux']->net()->format() }}</dd></div>
                    </dl>
                @endif
            @endif
        </form>
    @endif
    <x-slot:footer>
        <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
        @if ($this->avanceMoisDisponibles !== [])
            <x-ui.button type="submit" form="avance-form" icon="document-check" loading="facturerAvance">{{ __('factures.avance.submit') }}</x-ui.button>
        @endif
    </x-slot:footer>
</x-ui.modal>
