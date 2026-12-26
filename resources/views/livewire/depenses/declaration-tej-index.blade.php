<div>
    <x-ui.page-header :title="__('tej.title')" :description="__('tej.description')" icon="cloud-arrow-up">
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="table-cells" wire:click="excel" loading="excel" :disabled="$certificats->isEmpty()">{{ __('tej.etat_excel') }}</x-ui.button>
            @if ($peutGerer)<x-ui.button icon="arrow-down-tray" wire:click="xml" loading="xml" :disabled="in_array($statut, ['vide', 'deposee', 'incomplet'], true)">{{ __('tej.fichier_xml') }}</x-ui.button>@endif
        </x-slot:actions>
    </x-ui.page-header>
    <x-depenses.nav />

    <section class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.stat :label="__('tej.stats.certificats')" :value="(string) $certificats->count()" icon="document-text" tone="night" />
        <x-ui.stat :label="__('tej.stats.retenu')" :value="$total->format()" icon="receipt-percent" tone="night" />
        <x-ui.stat :label="__('tej.stats.a_completer')" :value="(string) $incomplets" icon="exclamation-triangle" :tone="$incomplets > 0 ? 'amber' : 'success'" />
        <x-ui.stat :label="__('tej.stats.echeance')" :value="\App\Support\Fmt::date($echeance)" icon="calendar" :tone="! in_array($statut, ['vide', 'deposee'], true) && $echeance->isPast() && ! $echeance->isToday() ? 'danger' : 'night'" />
    </section>

    <div class="mb-6 flex flex-wrap items-center gap-x-4 gap-y-3 rounded-xl bg-night-50 p-4 text-sm text-night-700 dark:bg-night-400/15 dark:text-night-200" aria-live="polite">
        <x-ui.badge :color="match ($statut) { 'deposee' => 'success', 'vide' => 'neutral', default => 'warning' }" dot>{{ __('tej.statuts.'.$statut) }}</x-ui.badge>
        <p class="min-w-60 flex-1">{{ __('tej.aide.'.$statut, $mouvements) }}@if ($enCours && $certificats->isNotEmpty()) {{ __('tej.mois_en_cours') }}@endif</p>
        @if ($peutGerer && $preparee)<x-ui.button size="sm" icon="check-badge" wire:click="ouvrirDepot">{{ __('tej.marquer') }}</x-ui.button>@endif
    </div>

    <x-ui.table>
        <x-slot:toolbar>
            <div class="flex w-full items-center gap-3 sm:w-auto"><label for="tej-mois" class="text-sm font-medium whitespace-nowrap">{{ __('tej.mois') }}</label><x-ui.input id="tej-mois" type="month" wire:model.live="mois" :max="today()->format('Y-m')" /></div>
        </x-slot:toolbar>
        <x-slot:head>
            <x-ui.th>{{ __('depenses.fields.date') }}</x-ui.th><x-ui.th>{{ __('depenses.fields.fournisseur_id') }}</x-ui.th><x-ui.th>{{ __('tej.export.nature') }}</x-ui.th>
            <x-ui.th align="right">{{ __('tej.export.ttc') }}</x-ui.th><x-ui.th align="right">{{ __('tej.export.rs') }}</x-ui.th><x-ui.th>{{ __('depenses.fields.statut') }}</x-ui.th>
        </x-slot:head>
        @forelse ($certificats as $c)
            @php $p = $c->paiement; $f = $c->fournisseur(); @endphp
            <tr wire:key="tej-{{ $p->id }}" class="align-top hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td class="whitespace-nowrap tabular">@date($p->date)<p class="font-mono text-xs text-ink-muted dark:text-slate-400">{{ $c->reference() }}</p></x-ui.td>
                <x-ui.td><a href="{{ route('depenses.show', $p->depense_id) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $p->depense->tiers() }}</a><p class="text-xs text-ink-muted dark:text-slate-400">{{ $p->depense->libelle }}</p></x-ui.td>
                <x-ui.td>
                    @if (\App\Support\Tej::connu($p->rs_code))<p>{{ __('tej.codes.'.$p->rs_code) }}</p>@endif
                    <p class="text-xs text-ink-muted dark:text-slate-400">@if ($p->rs_code && $c->dansFichier())<span class="font-mono">{{ $p->rs_code }}</span> · @endif{{ $p->tauxLabel() }}</p>
                    @if ($peutGerer)<button type="button" wire:click="ouvrirCode({{ $p->id }})" class="mt-1 text-xs font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ $p->rs_code ? __('ui.edit') : __('tej.choisir_code') }}<span class="sr-only"> — {{ $c->reference() }}</span></button>@endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">{{ $c->total('ttc')->format() }}@if (count($c->operations) > 1)<p class="text-xs text-ink-muted dark:text-slate-400">{{ trans_choice('tej.operations', count($c->operations), ['count' => count($c->operations)]) }}</p>@endif</x-ui.td>
                <x-ui.td align="right" class="font-semibold whitespace-nowrap">{{ $p->montant->format() }}</x-ui.td>
                <x-ui.td>
                    <x-ui.badge :color="! $c->dansFichier() ? 'neutral' : ($c->problemes === [] ? 'success' : 'warning')" dot>{{ ! $c->dansFichier() ? __('tej.hors_fichier') : ($c->problemes === [] ? __('tej.complet') : __('tej.statuts.incomplet')) }}</x-ui.badge>
                    @if ($c->problemes !== [])<ul class="mt-1.5 list-disc space-y-0.5 pl-4 text-xs text-amber-800 dark:text-amber-300">@foreach ($c->problemes as $x)<li>{{ __('tej.problemes.'.$x) }}</li>@endforeach</ul>@endif
                    @foreach ($c->remarques as $x)<p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ __('tej.remarques.'.$x) }}</p>@endforeach
                    @if ($peutGerer && $f && array_intersect($c->problemes, \App\Services\Tej\CertificatTej::FOURNISSEUR) !== [])<a href="{{ route('depenses.fournisseurs', ['fiche' => $f->id]) }}" wire:navigate class="mt-1 inline-block text-xs font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ __('tej.completer') }}</a>@endif
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="6"><x-ui.empty-state :title="__('tej.empty_title')" :description="__('depenses.retenues.empty_text')" illustration="invoice" /></td></tr>
        @endforelse
    </x-ui.table>

    @if ($historique->isNotEmpty())
        <x-ui.card :title="__('tej.historique')" class="mt-6">
            <ul class="divide-y divide-slate-100 dark:divide-white/8">
                @foreach ($historique as $d)
                    <li wire:key="declaration-{{ $d->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <p class="font-mono text-sm font-semibold text-ink dark:text-white">{{ $d->fichier }}</p>
                            <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('tej.actes')[$d->acte] }} · {{ $d->montant->format() }} · {{ __('tej.contenu', array_map('count', $d->mouvements)) }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <x-ui.badge :color="$d->depose_le ? 'success' : 'warning'" dot>{{ $d->depose_le ? __('tej.depose_le').' '.\App\Support\Fmt::date($d->depose_le) : __('tej.prepare_le', ['date' => \App\Support\Fmt::date($d->updated_at)]) }}</x-ui.badge>
                            @if ($peutGerer)
                                @if ($d->depose_le)<x-ui.button size="sm" variant="ghost" icon="arrow-down-tray" wire:click="telecharger({{ $d->id }})">XML</x-ui.button>@endif
                                @if ($d->id === $dernierDepot)<x-ui.button size="sm" variant="ghost" icon="arrow-uturn-left" wire:click="annulerDepot({{ $d->id }})" wire:confirm="{{ __('tej.annuler_depot_confirm') }}">{{ __('tej.annuler_depot') }}</x-ui.button>@endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif

    @if ($peutGerer)
        <x-ui.modal wire:model="showCode" :title="__('tej.nature')" icon="hashtag">
            <x-ui.field :label="__('tej.nature')" for="tej-code" error="rs_code" required>
                <x-ui.select id="tej-code" wire:model="rs_code">
                    <option value="">{{ __('depenses.choose') }}</option>
                    @foreach (\App\Support\Tej::groupes() as $groupe => $codes)<optgroup label="{{ $groupe }}">@foreach ($codes as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach</optgroup>@endforeach
                </x-ui.select>
            </x-ui.field>
            <x-slot:footer><x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button><x-ui.button icon="check" wire:click="enregistrerCode" loading="enregistrerCode">{{ __('ui.save') }}</x-ui.button></x-slot:footer>
        </x-ui.modal>
        <x-ui.modal wire:model="showDepot" :title="__('tej.marquer_titre')" icon="check-badge">
            <x-ui.field :label="__('tej.depose_le')" for="deposeLe" required><x-ui.input id="deposeLe" type="date" wire:model="deposeLe" /></x-ui.field>
            <x-slot:footer><x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button><x-ui.button icon="check" wire:click="marquerDepose" loading="marquerDepose">{{ __('ui.confirm') }}</x-ui.button></x-slot:footer>
        </x-ui.modal>
    @endif
</div>
