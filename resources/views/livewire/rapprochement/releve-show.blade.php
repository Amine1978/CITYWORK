@php $c = $this->compteurs; @endphp
<div>
    <a href="{{ route('rapprochement.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white">
        <x-heroicon-m-arrow-left class="size-4" aria-hidden="true" />{{ __('rapprochement.back') }}
    </a>

    <x-ui.page-header :title="$releve->fichier" :description="__('rapprochement.show_description', [
        'date' => \App\Support\Fmt::dateTime($releve->created_at),
        'periode' => $releve->du ? __('rapprochement.period', ['du' => \App\Support\Fmt::date($releve->du), 'au' => \App\Support\Fmt::date($releve->au)]) : '—',
    ])" icon="arrows-right-left">
        @if ($suggestions > 0)
            <x-slot:actions>
                <x-ui.button icon="check-circle" wire:click="validerTout" loading="validerTout"
                    wire:confirm="{{ trans_choice('rapprochement.validate_all_confirm', $suggestions, ['count' => $suggestions]) }}">
                    {{ trans_choice('rapprochement.validate_all', $suggestions, ['count' => $suggestions]) }}
                </x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    {{-- Bilan de l'import --}}
    <div class="mb-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat :label="__('rapprochement.kpi.to_process')" :value="$c['a_traiter']" icon="clock" :tone="$c['a_traiter'] > 0 ? 'amber' : 'success'"
            :hint="__('rapprochement.kpi.to_process_hint', ['montant' => $resteATraiter->format()])" />
        <x-ui.stat :label="__('rapprochement.kpi.reconciled')" :value="$c['rapprochee']" icon="check-badge" tone="success"
            :hint="__('rapprochement.kpi.reconciled_hint')" />
        <x-ui.stat :label="__('rapprochement.kpi.validated')" :value="$c['validee']" icon="document-check" tone="primary"
            :hint="__('rapprochement.kpi.validated_hint')" />
        <x-ui.stat :label="__('rapprochement.kpi.ignored')" :value="($voitDebits ? 0 : $releve->ignorees_debit) + $releve->ignorees_compte + $c['doublon'] + $c['ignoree']" icon="no-symbol" tone="night"
            :hint="collect(($voitDebits ? [] : ['debits' => $releve->ignorees_debit]) + ['autres' => $releve->ignorees_compte, 'doublons' => $c['doublon'], 'ignorees' => $c['ignoree']])
                ->map(fn ($n, $k) => trans_choice('rapprochement.kpi.ignored_parts.'.$k, $n, ['count' => $n]))->implode(' · ')" />
    </div>

    <x-ui.table :paginator="$this->lignes">
        <x-slot:toolbar>
            <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 dark:bg-white/6" role="group" aria-label="{{ __('rapprochement.filter') }}">
                @foreach (['toutes', 'a_traiter', 'traitees'] as $v)
                    <button type="button" wire:click="$set('vue', '{{ $v }}')" aria-pressed="{{ $vue === $v ? 'true' : 'false' }}"
                        @class(['rounded-lg px-3 py-1.5 text-sm font-medium transition duration-150 focus-visible:outline-2 focus-visible:outline-primary-600',
                            'bg-white text-ink shadow-sm dark:bg-white/10 dark:text-white' => $vue === $v,
                            'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $vue !== $v])>
                        {{ __('rapprochement.views.'.$v) }}
                    </button>
                @endforeach
            </div>
            <p class="text-xs text-ink-muted sm:ml-auto dark:text-slate-400">{{ __('rapprochement.score_legend', ['seuil' => $seuil]) }}</p>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th>{{ __('rapprochement.columns.operation') }}</x-ui.th>
            <x-ui.th align="right">{{ __('rapprochement.columns.montant') }}</x-ui.th>
            <x-ui.th>{{ __('rapprochement.columns.facture') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>

        @forelse ($this->lignes as $l)
            @php $aTraiter = $l->statut === \App\Enums\StatutLigneReleve::ATraiter; @endphp
            <tr wire:key="ligne-{{ $l->id }}" @class(['align-top transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2', 'opacity-60' => in_array($l->statut, [\App\Enums\StatutLigneReleve::Ignoree, \App\Enums\StatutLigneReleve::Doublon], true)])>
                <x-ui.td class="min-w-64">
                    <p class="flex flex-wrap items-center gap-2">
                        <span class="tabular text-sm font-semibold">@date($l->date_operation)</span>
                        <x-ui.badge :color="$l->statut->color()" dot>{{ $l->statut->label() }}</x-ui.badge>
                    </p>
                    <p class="mt-1 max-w-md text-sm break-words">{{ $l->libelle }}</p>
                    <p class="mt-0.5 font-mono text-xs text-ink-muted dark:text-slate-400">
                        {{ __('rapprochement.line_meta', ['position' => $l->position]) }}@if ($l->reference) · {{ __('rapprochement.ref', ['ref' => $l->reference]) }}@endif @if ($l->compte) · {{ $l->compte }}@endif
                    </p>
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    <p class="tabular font-semibold">{{ $l->montant->format() }}</p>
                    <p class="mt-1 inline-flex items-center gap-1 text-xs text-ink-muted dark:text-slate-400">
                        <x-dynamic-component :component="'heroicon-o-'.$l->mode->icon()" class="size-4" aria-hidden="true" />{{ $l->mode->label() }}
                    </p>
                </x-ui.td>
                <x-ui.td class="min-w-60">
                    @if ($l->facture)
                        <a href="{{ route('factures.show', $l->facture_id) }}" class="font-mono text-sm font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $l->facture->numero }}</a>
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ $l->facture->client->raison_sociale }} · {{ $l->facture->client->compte_comptable }}</p>
                        @if ($aTraiter)
                            <p class="mt-0.5 text-xs text-ink-muted dark:text-slate-400">{{ __('rapprochement.rest', ['reste' => $l->facture->reste()->format()]) }}</p>
                        @endif
                        @if ($l->score !== null && $l->statut !== \App\Enums\StatutLigneReleve::Rapprochee)
                            <div class="mt-1.5 flex flex-wrap items-center gap-1">
                                <x-ui.badge color="primary">{{ __('rapprochement.score', ['score' => $l->score]) }}</x-ui.badge>
                                @foreach ($l->raisons ?? [] as $raison)
                                    <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-ink-muted dark:bg-white/8 dark:text-slate-300">{{ __('rapprochement.reasons.'.$raison, ['points' => \App\Services\Rapprochement\Rapprochement::POINTS[$raison]]) }}</span>
                                @endforeach
                            </div>
                        @elseif ($aTraiter)
                            <x-ui.badge color="info" class="mt-1.5">{{ __('rapprochement.manual_choice') }}</x-ui.badge>
                        @endif
                        @if ($l->statut === \App\Enums\StatutLigneReleve::Rapprochee && $l->reglement)
                            <p class="mt-1 text-xs font-medium text-emerald-700 dark:text-emerald-300">{{ __('factures.payment.reconciled', ['date' => \App\Support\Fmt::date($l->reglement->rapproche_le)]) }}</p>
                        @endif
                    @elseif ($aTraiter)
                        <p class="text-sm text-amber-700 dark:text-amber-300">{{ __('rapprochement.no_suggestion') }}</p>
                    @else
                        <span class="text-ink-muted">—</span>
                    @endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    <div class="inline-flex flex-wrap justify-end gap-1.5">
                        @if ($aTraiter)
                            @if ($l->facture_id)
                                <x-ui.button size="sm" icon="check" wire:click="valider({{ $l->id }})" loading="valider({{ $l->id }})">{{ __('rapprochement.validate') }}</x-ui.button>
                            @endif
                            <x-ui.button variant="secondary" size="sm" icon="pencil-square" wire:click="ouvrirChoix({{ $l->id }})">{{ $l->facture_id ? __('rapprochement.change') : __('rapprochement.choose') }}</x-ui.button>
                            <x-ui.button variant="ghost" size="sm" icon="no-symbol" wire:click="ignorer({{ $l->id }})" :title="__('rapprochement.ignore')"><span class="sr-only">{{ __('rapprochement.ignore') }}</span></x-ui.button>
                        @elseif (in_array($l->statut, [\App\Enums\StatutLigneReleve::Ignoree, \App\Enums\StatutLigneReleve::Doublon], true))
                            <x-ui.button variant="ghost" size="sm" icon="arrow-uturn-left" wire:click="retablir({{ $l->id }})">{{ __('rapprochement.restore') }}</x-ui.button>
                        @endif
                    </div>
                </x-ui.td>
            </tr>
        @empty
            <tr>
                <td colspan="4">
                    <x-ui.empty-state :title="__('rapprochement.empty_title')" :description="$vue === 'a_traiter' ? __('rapprochement.empty_done') : null" illustration="invoice" />
                </td>
            </tr>
        @endforelse
    </x-ui.table>

    @if ($voitDebits)
        <livewire:rapprochement.debits-releve :releve="$releve" />
    @endif

    {{-- Choix de la facture --}}
    <x-ui.modal wire:model="showChoix" :title="__('rapprochement.choose_title')" icon="document-magnifying-glass" width="max-w-2xl">
        @if ($ligne = $this->choixLigne)
            <div class="mb-4 rounded-xl bg-slate-50 p-4 text-sm dark:bg-white/4">
                <p class="flex flex-wrap items-center justify-between gap-2">
                    <span class="tabular font-semibold">@date($ligne->date_operation)</span>
                    <span class="tabular text-base font-bold">{{ $ligne->montant->format() }}</span>
                </p>
                <p class="mt-1 text-ink-muted dark:text-slate-400">{{ $ligne->libelle }}</p>
            </div>
            <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.250ms="choixRecherche" :placeholder="__('rapprochement.choose_search')" :aria-label="__('ui.search')" />
            <ul class="mt-3 max-h-80 divide-y divide-slate-100 overflow-y-auto rounded-xl ring-1 ring-slate-200 dark:divide-white/6 dark:ring-white/10">
                @forelse ($this->candidats as $s)
                    <li wire:key="cand-{{ $s->facture->id }}">
                        <button type="button" wire:click="choisir({{ $s->facture->id }})"
                            @class(['flex w-full items-center justify-between gap-3 px-4 py-3 text-left transition duration-150 hover:bg-primary-50/60 focus-visible:bg-primary-50 focus-visible:outline-none dark:hover:bg-primary-400/10',
                                'bg-primary-50/40 dark:bg-primary-400/5' => $s->facture->id === $ligne->facture_id])>
                            <span class="min-w-0">
                                <span class="font-mono text-sm font-semibold">{{ $s->facture->numero }}</span>
                                <span class="block truncate text-xs text-ink-muted dark:text-slate-400">{{ $s->facture->client->raison_sociale }} · {{ $s->facture->client->compte_comptable }} · {{ __('rapprochement.due', ['date' => \App\Support\Fmt::date($s->facture->echeance)]) }}</span>
                            </span>
                            <span class="shrink-0 text-right">
                                <span class="tabular block text-sm font-semibold">{{ __('rapprochement.rest', ['reste' => $s->facture->reste()->format()]) }}</span>
                                @if ($s->score > 0)
                                    <x-ui.badge :color="$s->score >= $seuil ? 'primary' : 'neutral'" class="mt-0.5">{{ __('rapprochement.score', ['score' => $s->score]) }}</x-ui.badge>
                                @endif
                            </span>
                        </button>
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-sm text-ink-muted dark:text-slate-400">{{ __('rapprochement.no_candidate') }}</li>
                @endforelse
            </ul>
            <p class="mt-2 text-xs text-ink-muted dark:text-slate-400">{{ __('rapprochement.choose_hint') }}</p>
        @endif
        <x-slot:footer>
            @if ($this->choixLigne?->facture_id)
                <x-ui.button variant="ghost" icon="x-mark" class="mr-auto" wire:click="retirerChoix">{{ __('rapprochement.remove_choice') }}</x-ui.button>
            @endif
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
