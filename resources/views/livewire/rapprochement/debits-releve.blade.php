@php use App\Enums\StatutLigneReleve; @endphp
<section class="mt-8" aria-labelledby="debits-titre">
    <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
        <div>
            <h2 id="debits-titre" class="text-lg font-semibold text-ink dark:text-white">{{ __('rapprochement.debits.title') }}</h2>
            <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('rapprochement.debits.description') }}</p>
        </div>
        @if ($compteurs['a_traiter'] > 0)<x-ui.badge color="warning" dot>{{ trans_choice('rapprochement.debits.to_process', $compteurs['a_traiter'], ['count' => $compteurs['a_traiter'], 'montant' => $reste->format()]) }}</x-ui.badge>@endif
    </div>
    <x-ui.table :paginator="$lignes">
        <x-slot:head>
            <x-ui.th>{{ __('rapprochement.columns.operation') }}</x-ui.th><x-ui.th align="right">{{ __('rapprochement.debits.amount') }}</x-ui.th>
            <x-ui.th>{{ __('rapprochement.debits.expense') }}</x-ui.th><x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>
        @foreach ($lignes as $l)
            @php $aTraiter = $l->statut === StatutLigneReleve::ATraiter; $ecartee = in_array($l->statut, [StatutLigneReleve::Ignoree, StatutLigneReleve::Doublon], true); @endphp
            <tr wire:key="debit-{{ $l->id }}" @class(['align-top hover:bg-slate-50/70 dark:hover:bg-white/2', 'opacity-60' => $ecartee])>
                <x-ui.td class="min-w-64">
                    <p class="flex flex-wrap items-center gap-2"><span class="tabular font-semibold">@date($l->date_operation)</span>
                        <x-ui.badge :color="$l->statut->color()" dot>{{ $l->statut === StatutLigneReleve::Validee ? __('rapprochement.debits.paid') : $l->statut->label() }}</x-ui.badge></p>
                    <p class="mt-1 max-w-md break-words">{{ $l->libelle }}</p>
                    <p class="mt-0.5 font-mono text-xs text-ink-muted dark:text-slate-400">{{ __('rapprochement.line_meta', ['position' => $l->position]) }}@if ($l->reference) · {{ __('rapprochement.ref', ['ref' => $l->reference]) }}@endif</p>
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap"><p class="font-semibold">{{ $l->montant->format() }}</p><p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ $l->mode->label() }}</p></x-ui.td>
                <x-ui.td class="min-w-56">
                    @if ($l->depense)
                        <a href="{{ route('depenses.show', $l->depense_id) }}" class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $l->depense->libelle }}</a>
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ $l->depense->fournisseur?->nom ?? __('depenses.no_supplier') }}@if ($aTraiter && ! $l->depense_paiement_id) · {{ __('rapprochement.rest', ['reste' => $l->depense->reste()->format()]) }}@endif</p>
                        @if ($aTraiter && $l->depensePaiement)<x-ui.badge color="info" class="mt-1.5">{{ __('rapprochement.debits.already_entered', ['date' => \App\Support\Fmt::date($l->depensePaiement->date)]) }}</x-ui.badge>
                        @elseif ($l->score !== null)
                            <div class="mt-1.5 flex flex-wrap gap-1">@foreach ($l->raisons ?? [] as $r)<span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-ink-muted dark:bg-white/8 dark:text-slate-300">{{ __('rapprochement.debits.reasons.'.$r, ['points' => \App\Services\Rapprochement\RapprochementDebits::POINTS[$r]]) }}</span>@endforeach</div>
                        @endif
                    @elseif ($aTraiter)
                        <p class="text-sm text-amber-700 dark:text-amber-300">{{ __('rapprochement.debits.none') }}</p>
                    @else
                        <span class="text-ink-muted">—</span>
                    @endif
                </x-ui.td>
                <x-ui.td align="right">
                    <div class="inline-flex flex-wrap justify-end gap-1.5">
                        @if ($aTraiter)
                            @if ($l->depense_id)
                                <x-ui.button size="sm" icon="check" wire:click="valider({{ $l->id }})" loading="valider({{ $l->id }})">{{ __('rapprochement.validate') }}</x-ui.button>
                                <x-ui.button size="sm" variant="secondary" icon="pencil-square" wire:click="ouvrirChoix({{ $l->id }})">{{ __('rapprochement.change') }}</x-ui.button>
                            @else
                                <x-ui.button size="sm" icon="plus" wire:click="ouvrirCreation({{ $l->id }})">{{ __('rapprochement.debits.create') }}</x-ui.button>
                                <x-ui.button size="sm" variant="secondary" icon="magnifying-glass" wire:click="ouvrirChoix({{ $l->id }})">{{ __('rapprochement.choose') }}</x-ui.button>
                            @endif
                            <x-ui.button size="sm" variant="ghost" icon="no-symbol" wire:click="ignorer({{ $l->id }})" :title="__('rapprochement.ignore')"><span class="sr-only">{{ __('rapprochement.ignore') }}</span></x-ui.button>
                        @elseif ($ecartee)
                            <x-ui.button size="sm" variant="ghost" icon="arrow-uturn-left" wire:click="retablir({{ $l->id }})">{{ __('rapprochement.restore') }}</x-ui.button>
                        @endif
                    </div>
                </x-ui.td>
            </tr>
        @endforeach
    </x-ui.table>
    <p class="mt-2 text-xs text-ink-muted dark:text-slate-400">{{ __('rapprochement.debits.ignore_hint') }}</p>

    <x-ui.modal wire:model="showChoix" :title="__('rapprochement.debits.choose_title')" icon="document-magnifying-glass" width="max-w-2xl">
        @if ($ligne)
            <p class="mb-4 flex justify-between gap-3 rounded-xl bg-slate-50 p-4 text-sm dark:bg-white/4"><span>{{ $ligne->libelle }}</span><strong class="whitespace-nowrap tabular">{{ $ligne->montant->format() }}</strong></p>
            <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.250ms="recherche" :placeholder="__('depenses.search')" :aria-label="__('ui.search')" />
            <ul class="mt-3 max-h-72 divide-y divide-slate-100 overflow-y-auto rounded-xl ring-1 ring-slate-200 dark:divide-white/6 dark:ring-white/10">
                @forelse ($candidats as $c)
                    <li wire:key="cd-{{ $c['depense']->id }}"><button type="button" wire:click="choisir({{ $c['depense']->id }})" class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left text-sm hover:bg-primary-50/60 focus-visible:bg-primary-50 focus-visible:outline-none dark:hover:bg-primary-400/10">
                        <span class="min-w-0"><span class="block truncate font-semibold">{{ $c['depense']->libelle }}</span><span class="text-xs text-ink-muted dark:text-slate-400">{{ $c['depense']->tiers() }} · {{ __('rapprochement.due', ['date' => \App\Support\Fmt::date($c['depense']->echeance)]) }}</span></span>
                        <span class="shrink-0 font-semibold tabular">{{ __('rapprochement.rest', ['reste' => $c['depense']->reste()->format()]) }}</span>
                    </button></li>
                @empty
                    <li class="px-4 py-8 text-center text-sm text-ink-muted dark:text-slate-400">{{ __('rapprochement.debits.no_candidate') }}</li>
                @endforelse
            </ul>
        @endif
        <x-slot:footer>
            @if ($ligne)<x-ui.button variant="ghost" icon="plus" class="mr-auto" wire:click="ouvrirCreation({{ $ligne->id }})">{{ __('rapprochement.debits.create') }}</x-ui.button>@endif
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.drawer wire:model="showCreation" :title="__('rapprochement.debits.create')" :description="__('rapprochement.debits.create_hint')">
        @if ($ligne)
            <p class="mb-5 flex justify-between gap-3 rounded-xl bg-slate-50 p-4 text-sm dark:bg-white/4"><span class="tabular">@date($ligne->date_operation)</span><strong class="tabular">{{ $ligne->montant->format() }}</strong></p>
            <form id="debit-form" wire:submit="creer" class="space-y-5">
                <x-ui.field :label="__('depenses.fields.libelle')" for="libelle" required><x-ui.input id="libelle" wire:model="libelle" maxlength="160" /></x-ui.field>
                <x-ui.field :label="__('depenses.fields.categorie_id')" for="categorie_id" required><x-ui.select id="categorie_id" wire:model.live="categorie_id"><option value="">{{ __('depenses.choose') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach</x-ui.select></x-ui.field>
                <x-ui.field :label="__('depenses.fields.fournisseur_id')" for="fournisseur_id"><x-ui.select id="fournisseur_id" wire:model="fournisseur_id"><option value="">{{ __('depenses.no_supplier') }}</option>@foreach ($fournisseurs as $f)<option value="{{ $f->id }}">{{ $f->nom }}</option>@endforeach</x-ui.select></x-ui.field>
                <x-ui.field :label="__('depenses.fields.taux')" for="taux"><x-ui.select id="taux" wire:model="taux"><option value="1900">19 %</option><option value="1300">13 %</option><option value="700">7 %</option><option value="0">{{ __('depenses.form.taux_zero') }}</option></x-ui.select></x-ui.field>
                <x-ui.checkbox id="debit-tva" wire:model="tva_deductible" :label="__('depenses.fields.tva_deductible')" :description="__('depenses.form.tva_deductible_hint')" />
            </form>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="debit-form" icon="check" loading="creer">{{ __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</section>
