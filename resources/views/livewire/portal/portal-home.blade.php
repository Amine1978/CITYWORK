<div>
    @if (! $client)
        <x-ui.card>
            <x-ui.empty-state :title="__('portal.not_linked_title')" :description="__('portal.not_linked_text')" illustration="desk" />
        </x-ui.card>
    @else
        <section class="mb-8">
            <h1 class="text-2xl font-bold text-ink sm:text-3xl dark:text-white">{{ __('portal.hello', ['name' => $client->contact ?: $client->raison_sociale]) }}</h1>
            <p class="mt-1 text-ink-muted dark:text-slate-400">{{ __('portal.intro', ['client' => $client->raison_sociale, 'centre' => \App\Models\Centre::current()->nom]) }}</p>
        </section>

        @foreach ($aSigner as $sig)
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-accent-300/60 bg-accent-50 px-5 py-4 dark:border-accent-400/20 dark:bg-accent-400/10" role="status">
                <p class="flex items-center gap-3 text-sm font-medium text-ink dark:text-white">
                    <x-heroicon-o-pencil-square class="size-6 shrink-0 text-accent-600 dark:text-accent-300" aria-hidden="true" />
                    {{ __('signatures.page.portal_banner', ['titre' => $sig->acte['title']]) }}
                </p>
                <x-ui.button size="sm" icon="pencil-square" :href="route('portal.signature', $sig)" wire:navigate>{{ __('signatures.page.portal_cta') }}</x-ui.button>
            </div>
        @endforeach

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <x-ui.stat :label="__('portal.kpi.rest')" :value="$reste->format()" icon="banknotes" :tone="$retard > 0 ? 'danger' : ($reste->isPositive() ? 'amber' : 'success')"
                :hint="$ouvertes->isEmpty() ? __('portal.kpi.rest_ok') : trans_choice('portal.kpi.rest_open', $ouvertes->count(), ['count' => $ouvertes->count()]).($retard > 0 ? ' '.trans_choice('portal.kpi.rest_late', $retard, ['count' => $retard]) : '')"
                :href="route('portal.factures', ['filtre' => 'ouvertes'])" />
            <x-ui.stat :label="__('portal.kpi.mail')" :value="$courriers->count()" icon="envelope" :tone="$courriers->isNotEmpty() ? 'amber' : 'primary'"
                :hint="trans_choice('portal.kpi.mail_hint', $courriers->count(), ['count' => $courriers->count()])" />
            <x-ui.stat :label="__('portal.kpi.contract')" :value="$contrat ? $contrat->etatLabel() : '—'" icon="document-text" tone="night"
                :hint="$contrat ? __('portal.kpi.contract_until', ['date' => \App\Support\Fmt::date($contrat->date_fin)]) : null" />
        </div>

        <div class="grid gap-6 lg:grid-cols-5">
            <div class="space-y-6 lg:col-span-3">
                {{-- Contrat --}}
                <x-ui.card :title="__('portal.contract.title')">
                    @if ($contrat)
                        <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                            <div><dt class="text-xs font-medium tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('portal.contract.formule') }}</dt><dd class="mt-1 font-semibold">{{ $contrat->formule->nom }}</dd></div>
                            <div><dt class="text-xs font-medium tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('portal.contract.bureau') }}</dt><dd class="mt-1 font-semibold">{{ $contrat->bureau->intitule ?? __('portal.contract.no_bureau') }}</dd></div>
                            <div><dt class="text-xs font-medium tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('portal.contract.period') }}</dt><dd class="mt-1 tabular">@date($contrat->date_debut) – @date($contrat->date_fin)</dd></div>
                            <div><dt class="text-xs font-medium tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('portal.contract.monthly') }}</dt><dd class="mt-1 tabular font-semibold">{{ $contrat->prixMensuelEffectif()->format() }}</dd></div>
                        </dl>
                        <div class="mt-5 flex flex-wrap gap-2">
                            @can('document', $contrat)
                                <x-ui.button variant="secondary" size="sm" icon="arrow-down-tray" :href="route('portal.contrats.download', [$contrat, 'contrat', 'pdf'])" target="_blank">{{ __('portal.contract.download_contract') }}</x-ui.button>
                            @endcan
                            @if ($contratSigne)
                                <x-ui.button variant="secondary" size="sm" icon="document-check" :href="route('portal.signature.pdf', $contratSigne)" target="_blank">{{ __('signatures.download_signed') }}</x-ui.button>
                            @endif
                            @can('attestation', $contrat)
                                <x-ui.button variant="soft" size="sm" icon="check-badge" :href="route('portal.contrats.download', [$contrat, 'attestation', 'pdf'])" target="_blank">{{ __('portal.contract.download_attestation') }}</x-ui.button>
                            @else
                                @if ($contrat->formule->estDomiciliation())
                                    <x-ui.button variant="soft" size="sm" icon="folder-open" :href="route('portal.dossier')" wire:navigate>{{ __('dossiers.portal.tab') }}</x-ui.button>
                                @endif
                            @endcan
                            @can('resiliation', $contrat)
                                <x-ui.button variant="secondary" size="sm" icon="document-minus" :href="route('portal.contrats.download', [$contrat, 'resiliation', 'pdf'])" target="_blank">{{ __('portal.contract.download_resiliation') }}</x-ui.button>
                            @endcan
                            @can('demanderResiliation', $contrat)
                                <x-ui.button variant="ghost" size="sm" icon="arrow-right-start-on-rectangle" wire:click="ouvrirResiliation">{{ __('resiliations.portal.action') }}</x-ui.button>
                            @endcan
                        </div>
                        @if ($contrat->formule->estDomiciliation() && ! auth()->user()->can('attestation', $contrat))
                            <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-100">{{ __('dossiers.portal.attestation_hint') }}</p>
                        @endif
                        @if ($contrat->resiliationDemandee())
                            <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-100">{{ __('resiliations.portal.pending', ['date' => \App\Support\Fmt::date($contrat->resiliation_souhaitee)]) }}</p>
                        @elseif ($contrat->statut === \App\Enums\StatutContrat::Resilie)
                            <p class="mt-4 rounded-lg bg-slate-100 p-3 text-sm text-ink-muted dark:bg-white/5 dark:text-slate-300">{{ __('resiliations.portal.done', ['date' => \App\Support\Fmt::date($contrat->date_fin)]) }}</p>
                        @elseif ($contrat->resiliation_statut === \App\Models\Contrat::RESILIATION_REFUSEE)
                            <p class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-500/10 dark:text-red-200">{{ __('resiliations.portal.refused', ['motif' => $contrat->resiliation_refus]) }}</p>
                        @endif
                        @if ($contrat->depot)
                            @php $dg = $contrat->depot; @endphp
                            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 px-4 py-3 text-sm dark:border-white/10">
                                <span class="flex items-center gap-2"><x-heroicon-o-shield-check class="size-5 text-primary-600" aria-hidden="true" />{{ __('depots.title') }}
                                    <x-ui.badge :color="match ($dg->statut) { 'solde' => 'neutral', 'encaisse' => 'success', default => 'warning' }">{{ __('depots.statuts.'.$dg->statut) }}</x-ui.badge></span>
                                <span class="tabular">{{ __('depots.held') }} : <strong>{{ $dg->solde()->format() }}</strong>@if ($dg->resteAEncaisser()->isPositive() && ! $dg->estSolde()) · {{ __('depots.to_cash') }} : {{ $dg->resteAEncaisser()->format() }}@endif</span>
                                @if ($dg->estSolde())
                                    <x-ui.button variant="ghost" size="sm" icon="document-text" :href="route('portal.depots.recu', $dg)" target="_blank">{{ __('depots.receipt') }}</x-ui.button>
                                @endif
                            </div>
                        @endif
                        @if ($avenants->isNotEmpty())
                            <div class="mt-5 border-t border-slate-100 pt-4 dark:border-white/6">
                                <h3 class="text-sm font-semibold text-ink dark:text-white">{{ __('avenants.portal_title') }}</h3>
                                <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/6">
                                    @foreach ($avenants as $a)
                                        @php $sig = $a->derniereSignature; @endphp
                                        <li wire:key="pav-{{ $a->id }}" class="flex flex-wrap items-start justify-between gap-2 py-3">
                                            <div class="min-w-0">
                                                <p class="flex flex-wrap items-center gap-2 text-sm"><span class="font-semibold">{{ $a->libelle() }}</span>
                                                    <x-ui.badge :color="$a->statutColor()" dot>{{ $a->statutLabel() }}</x-ui.badge></p>
                                                <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('avenants.effect_on', ['date' => \App\Support\Fmt::date($a->date_effet)]) }} · {{ implode(' · ', $a->resume()) }}</p>
                                            </div>
                                            <div class="flex flex-wrap gap-1">
                                                @if ($sig?->estSignee())
                                                    <x-ui.button variant="secondary" size="sm" icon="document-check" :href="route('portal.signature.pdf', $sig)" target="_blank">{{ __('signatures.download_signed') }}</x-ui.button>
                                                @else
                                                    <x-ui.button variant="ghost" size="sm" icon="arrow-down-tray" :href="route('portal.avenants.download', [$a, 'pdf'])" target="_blank">{{ __('avenants.portal_download') }}</x-ui.button>
                                                @endif
                                                @if ($sig && $sig->statut === \App\Models\SignatureContrat::ENVOYEE && $sig->expire_le->isFuture())
                                                    <x-ui.button size="sm" icon="pencil-square" :href="route('portal.signature', $sig)" wire:navigate>{{ __('avenants.portal_sign') }}</x-ui.button>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @else
                        <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('portal.contract.none') }}</p>
                    @endif
                </x-ui.card>

                {{-- Réservations de bureau à venir (annulables) --}}
                @if ($bureauxAVenir->isNotEmpty())
                    <x-ui.card :title="__('portal.bureaux_title')">
                        <ul class="divide-y divide-slate-100 dark:divide-white/5">
                            @foreach ($bureauxAVenir as $o)
                                <li class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0" wire:key="pb-{{ $o->id }}">
                                    <div class="text-sm">
                                        <p class="font-semibold">{{ $o->bureau->intitule }}</p>
                                        <p class="text-ink-muted tabular dark:text-slate-400">@date($o->du) – @date($o->au)</p>
                                    </div>
                                    <x-ui.button variant="ghost" size="sm" icon="x-circle" wire:click="demanderAnnulationBureau({{ $o->id }})">{{ __('ui.cancel') }}</x-ui.button>
                                </li>
                            @endforeach
                        </ul>
                    </x-ui.card>
                @endif

                {{-- Factures à régler --}}
                <x-ui.card :title="__('portal.open_invoices')" :description="$ouvertes->isNotEmpty() ? __('portal.pay_hint') : null" :padding="false">
                    @if ($ouvertes->isEmpty())
                        <x-ui.empty-state :title="__('portal.open_invoices_empty')" illustration="invoice" class="py-8" />
                    @else
                        <ul class="divide-y divide-slate-100 dark:divide-white/6">
                            @foreach ($ouvertes as $f)
                                <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                                    <div class="min-w-0">
                                        <p class="font-mono text-sm font-semibold">{{ $f->numero }}</p>@if ($f->estMemoire()) <x-ui.badge color="info">{{ __('factures.memoire.short') }}</x-ui.badge>@endif
                                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('portal.due', ['date' => \App\Support\Fmt::date($f->echeance)]) }}</p>
                                    </div>
                                    <div class="flex items-center gap-3">
                                        <x-ui.badge :color="$f->statutColor()" dot>{{ $f->statutLabel() }}</x-ui.badge>
                                        <span class="tabular font-semibold">{{ $f->reste()->format() }}</span>
                                        <x-ui.button variant="ghost" size="sm" icon="arrow-down-tray" :href="route('portal.factures.download', [$f, 'pdf'])" target="_blank" :title="__('portal.download_pdf', ['numero' => $f->numero])">
                                            <span class="sr-only">{{ __('portal.download_pdf', ['numero' => $f->numero]) }}</span>
                                        </x-ui.button>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <x-slot:footer>
                        <a href="{{ route('portal.factures') }}" class="text-sm font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ __('portal.all_invoices') }}</a>
                    </x-slot:footer>
                </x-ui.card>
            </div>

            <div class="space-y-6 lg:col-span-2">
                {{-- Courrier --}}
                <x-ui.card :title="__('portal.mail')" :padding="false">
                    @if ($courriers->isEmpty())
                        <x-ui.empty-state :title="__('portal.mail_empty')" illustration="mail" class="py-8" />
                    @else
                        <ul class="divide-y divide-slate-100 dark:divide-white/6">
                            @foreach ($courriers as $c)
                                <li class="flex items-center gap-3 px-5 py-3">
                                    <span class="inline-flex size-9 items-center justify-center rounded-xl bg-amber-50 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300">
                                        <x-dynamic-component :component="'heroicon-o-'.$c->type->icon()" class="size-5" aria-hidden="true" />
                                    </span>
                                    <div class="min-w-0 text-sm">
                                        <p class="font-medium">{{ $c->type->label() }}@if ($c->expediteur) <span class="font-normal text-ink-muted dark:text-slate-400">{{ __('portal.mail_from', ['expediteur' => $c->expediteur]) }}</span>@endif</p>
                                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('portal.mail_received', ['date' => \App\Support\Fmt::date($c->recu_le)]) }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.card>

                {{-- Règlements --}}
                <x-ui.card :title="__('portal.payments')" :padding="false">
                    @if ($reglements->isEmpty())
                        <p class="px-5 py-6 text-sm text-ink-muted dark:text-slate-400">{{ __('portal.payments_empty') }}</p>
                    @else
                        <ul class="divide-y divide-slate-100 dark:divide-white/6">
                            @foreach ($reglements as $r)
                                <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                                    <div class="min-w-0">
                                        <p class="font-medium">{{ $r->mode->label() }} <span class="font-mono text-xs text-ink-muted dark:text-slate-400">· {{ $r->facture->numero }}</span></p>
                                        <p class="text-xs text-ink-muted dark:text-slate-400">@date($r->date)</p>
                                    </div>
                                    <span class="tabular font-semibold">{{ $r->montant->format() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.card>
            </div>
        </div>
    @endif

    <x-ui.modal wire:model="showResiliation" :title="__('resiliations.portal.title')" icon="arrow-right-start-on-rectangle" width="max-w-lg">
        @if ($contrat && $showResiliation)
            <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('resiliations.portal.intro', ['preavis' => config('citywork.preavis_mois'), 'date' => \App\Support\Fmt::date($contrat->sortieAuPlusTot())]) }}</p>
            <x-ui.field class="mt-4" :label="__('resiliations.portal.souhaitee')" for="pr-souhaitee" error="resSouhaitee" required>
                <x-ui.input id="pr-souhaitee" type="date" wire:model="resSouhaitee" min="{{ $contrat->sortieAuPlusTot()->toDateString() }}" max="{{ $contrat->date_fin->toDateString() }}" />
            </x-ui.field>
            <x-ui.field class="mt-4" :label="__('resiliations.portal.motif')" for="pr-motif" error="resMotif">
                <x-ui.textarea id="pr-motif" wire:model="resMotif" rows="2" maxlength="255" />
            </x-ui.field>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button icon="paper-airplane" wire:click="demanderResiliation" loading="demanderResiliation">{{ __('resiliations.portal.send') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="showAnnulerBureau" :title="__('annulations.portal_confirm_title')" icon="x-circle" tone="danger">
        @if ($devis = $this->devisAnnulationBureau())
            <p class="text-sm font-semibold text-ink dark:text-white">{{ $devis->libelle ?: '' }}</p>
            @include('livewire.partials.annulation-frais', ['devis' => $devis, 'type' => 'bureau', 'modifiable' => false, 'avertissement' => __('portal.bureau_cancel_contract')])
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.back') }}</x-ui.button>
            @if ($this->devisAnnulationBureau()?->possible())
                <x-ui.button variant="danger" icon="x-circle" wire:click="annulerBureau" loading="annulerBureau">{{ __('annulations.confirm') }}</x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.modal>
</div>
