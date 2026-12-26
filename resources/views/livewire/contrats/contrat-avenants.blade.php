<div id="avenants">
    @php
        $contrat = $this->contrat;
        $avenants = $this->avenants;
        $peutCreer = $contrat && auth()->user()->can('create', [\App\Models\Avenant::class, $contrat]);
    @endphp

    @if ($contrat || $avenants->isNotEmpty())
        <x-ui.card :title="__('avenants.title_plural')" :description="__('avenants.card_hint')" :padding="false">
            @if ($peutCreer)
                <x-slot:actions>
                    <x-ui.button size="sm" variant="soft" icon="document-plus" wire:click="nouveau">{{ __('avenants.new') }}</x-ui.button>
                </x-slot:actions>
            @endif

            @if ($avenants->isEmpty())
                <p class="p-5 text-sm text-ink-muted dark:text-slate-400">{{ __('avenants.none') }}</p>
            @else
                <ul class="divide-y divide-slate-100 dark:divide-white/6">
                    @foreach ($avenants as $a)
                        @php $sig = $a->derniereSignature; @endphp
                        <li wire:key="av-{{ $a->id }}" class="flex flex-wrap items-start justify-between gap-3 px-5 py-4">
                            <div class="min-w-0 flex-1">
                                <p class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold text-ink dark:text-white">{{ $a->libelle() }}</span>
                                    <x-ui.badge :color="$a->statutColor()" dot>{{ $a->statutLabel() }}</x-ui.badge>
                                    @if ($a->statut === \App\Models\Avenant::APPLIQUE)
                                        <span class="text-xs text-ink-muted dark:text-slate-400">{{ $a->valide_manuellement ? __('avenants.applied_manual', ['date' => \App\Support\Fmt::date($a->applique_le)]) : __('avenants.applied_signed', ['date' => \App\Support\Fmt::date($a->applique_le)]) }}</span>
                                    @elseif ($sig && $sig->statut === \App\Models\SignatureContrat::ENVOYEE)
                                        <span class="text-xs text-ink-muted dark:text-slate-400">{{ __('avenants.sent_to', ['email' => $sig->email, 'date' => \App\Support\Fmt::date($sig->envoyee_le)]) }}</span>
                                    @endif
                                </p>
                                <p class="mt-0.5 text-sm text-ink-muted dark:text-slate-400">{{ __('avenants.effect_on', ['date' => \App\Support\Fmt::date($a->date_effet)]) }}</p>
                                <ul class="mt-2 space-y-0.5 text-sm text-ink dark:text-slate-200">
                                    @foreach ($a->resume() as $ligne)
                                        <li class="flex gap-2"><x-heroicon-m-arrow-right class="mt-0.5 size-4 shrink-0 text-primary-600 dark:text-primary-300" aria-hidden="true" />{{ $ligne }}</li>
                                    @endforeach
                                </ul>
                                @if ($a->erreur)
                                    <p class="mt-2 rounded-lg bg-red-50 p-2 text-xs text-red-800 dark:bg-red-400/10 dark:text-red-200" role="alert">{{ $a->erreur }}</p>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-1">
                                <x-ui.button variant="ghost" size="sm" icon="eye" :href="route('avenants.document', $a)" wire:navigate :title="__('avenants.document')" :aria-label="__('avenants.document')" />
                                @if ($sig?->estSignee())
                                    <x-ui.button variant="ghost" size="sm" icon="document-check" :href="route('avenants.signature.pdf', $a)" target="_blank" :title="__('avenants.signed_pdf')" :aria-label="__('avenants.signed_pdf')" />
                                @endif
                                @can('update', $a)
                                    <x-ui.button variant="ghost" size="sm" icon="pencil-square" wire:click="modifier({{ $a->id }})" :title="__('ui.edit')" :aria-label="__('ui.edit')" />
                                @endcan
                                @can('signer', $a)
                                    @if ($sig && $sig->statut === \App\Models\SignatureContrat::ENVOYEE)
                                        <x-ui.button variant="ghost" size="sm" icon="arrow-path" wire:click="relancerSignature({{ $sig->id }})" :title="__('signatures.remind')" :aria-label="__('signatures.remind')" />
                                    @else
                                        <x-ui.button variant="soft" size="sm" icon="pencil-square" wire:click="preparerSignature({{ $a->id }})">{{ __('avenants.send') }}</x-ui.button>
                                    @endif
                                @endcan
                                @can('appliquer', $a)
                                    <x-ui.button size="sm" icon="check-badge" wire:click="confirmerAppliquer({{ $a->id }})">{{ __('avenants.apply') }}</x-ui.button>
                                @endcan
                                @can('annuler', $a)
                                    <x-ui.button variant="ghost" size="sm" icon="x-mark" wire:click="annuler({{ $a->id }})"
                                        wire:confirm="{{ $a->statut === \App\Models\Avenant::BROUILLON ? __('avenants.delete_confirm') : __('avenants.cancel_confirm') }}"
                                        :title="__('avenants.cancel')" :aria-label="__('avenants.cancel')" />
                                @endcan
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>
    @endif

    {{-- Préparation de l'avenant --}}
    @if ($contrat)
        <x-ui.drawer wire:model="showForm" :title="$editingId ? __('avenants.edit') : __('avenants.new')"
            :description="__('avenants.form_hint', ['formule' => $contrat->formule->nom, 'du' => \App\Support\Fmt::date($contrat->date_debut), 'au' => \App\Support\Fmt::date($contrat->date_fin)])" width="max-w-2xl">
            <form id="avenant-form" wire:submit="enregistrer" class="space-y-5">
                <x-ui.field :label="__('avenants.fields.date_effet')" for="av-effet" error="date_effet" :hint="__('avenants.fields.date_effet_hint')" required>
                    <x-ui.input id="av-effet" type="date" wire:model.live="date_effet" />
                </x-ui.field>

                <fieldset class="space-y-4 rounded-xl border border-slate-200 p-4 dark:border-white/10">
                    <legend class="px-1 text-sm font-semibold text-ink dark:text-white">{{ __('avenants.section_conditions') }}</legend>
                    <x-ui.field :label="__('avenants.fields.formule')" for="av-formule" error="formule_id" :hint="__('avenants.fields.formule_hint')">
                        <x-ui.select id="av-formule" wire:model.live="formule_id">
                            @foreach ($this->formules as $f)
                                <option value="{{ $f->id }}">{{ $f->nom }}{{ $f->id === $contrat->formule_id ? ' — '.__('avenants.current') : '' }}</option>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>

                    <div class="space-y-2">
                        <x-ui.checkbox id="av-change-prix" wire:model.live="change_prix" :label="__('avenants.fields.change_prix')"
                            :description="__('avenants.current_price', ['prix' => $contrat->prixMensuelEffectif()->format()])" />
                        @if ($change_prix)
                            <x-ui.field :label="__('avenants.fields.prix')" for="av-prix" error="prix" :hint="__('avenants.fields.prix_hint')" required>
                                <x-ui.input id="av-prix" wire:model="prix" inputmode="decimal" suffix="TND HT" />
                            </x-ui.field>
                        @endif
                    </div>

                    <div class="space-y-2">
                        <x-ui.checkbox id="av-change-bureau" wire:model.live="change_bureau" :label="__('avenants.fields.change_bureau')"
                            :description="__('avenants.current_bureau', ['bureau' => $contrat->bureau->intitule ?? __('avenants.aucun_bureau')])" />
                        @if ($change_bureau)
                            <x-ui.field :label="__('avenants.fields.bureau')" for="av-bureau" error="bureau_id" :hint="__('avenants.fields.bureau_hint')">
                                <x-ui.select id="av-bureau" wire:model="bureau_id">
                                    <option value="">{{ __('avenants.aucun_bureau') }}</option>
                                    @foreach ($this->bureaux as $b)
                                        <option value="{{ $b->id }}">{{ $b->intitule }}{{ $b->id === $contrat->bureau_id ? ' — '.__('avenants.current') : '' }}</option>
                                    @endforeach
                                </x-ui.select>
                            </x-ui.field>
                        @endif
                    </div>

                    <x-ui.field :label="__('avenants.fields.date_fin')" for="av-fin" error="date_fin" :hint="__('avenants.fields.date_fin_hint')" required>
                        <x-ui.input id="av-fin" type="date" wire:model.live="date_fin" />
                    </x-ui.field>
                </fieldset>

                <fieldset class="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-white/10">
                    <legend class="px-1 text-sm font-semibold text-ink dark:text-white">{{ __('avenants.section_services') }}</legend>
                    <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('avenants.services_hint') }}</p>
                    @foreach ($services as $i => $s)
                        <div wire:key="av-svc-{{ $i }}" class="grid items-end gap-2 rounded-lg bg-slate-50 p-3 sm:grid-cols-12 dark:bg-white/3">
                            <x-ui.field class="sm:col-span-12" :label="__('avenants.fields.catalogue')" for="av-svc-{{ $i }}-cat">
                                <x-ui.select id="av-svc-{{ $i }}-cat" wire:model.live="services.{{ $i }}.service_id">
                                    <option value="">{{ __('avenants.free_service') }}</option>
                                    @foreach ($this->catalogue as $c)
                                        <option value="{{ $c->id }}">{{ $c->nom }} — {{ $c->prix_unitaire->format() }} / {{ $c->unite }}</option>
                                    @endforeach
                                </x-ui.select>
                            </x-ui.field>
                            <x-ui.field class="sm:col-span-6" :label="__('avenants.fields.service')" for="av-svc-{{ $i }}-nom" error="services.{{ $i }}.designation" required>
                                <x-ui.input id="av-svc-{{ $i }}-nom" wire:model.blur="services.{{ $i }}.designation" maxlength="150" />
                            </x-ui.field>
                            <x-ui.field class="sm:col-span-2" :label="__('avenants.fields.quantite')" for="av-svc-{{ $i }}-qte" error="services.{{ $i }}.quantite" required>
                                <x-ui.input id="av-svc-{{ $i }}-qte" type="number" min="1" wire:model.blur="services.{{ $i }}.quantite" />
                            </x-ui.field>
                            <x-ui.field class="sm:col-span-3" :label="__('avenants.fields.prix_service')" for="av-svc-{{ $i }}-prix" error="services.{{ $i }}.prix" required>
                                <x-ui.input id="av-svc-{{ $i }}-prix" wire:model.blur="services.{{ $i }}.prix" inputmode="decimal" />
                            </x-ui.field>
                            <div class="sm:col-span-1">
                                <x-ui.button variant="ghost" size="sm" icon="trash" wire:click="retirerService({{ $i }})" :title="__('avenants.remove_service')" :aria-label="__('avenants.remove_service')" />
                            </div>
                        </div>
                    @endforeach
                    <x-ui.button variant="secondary" size="sm" icon="plus" wire:click="ajouterService">{{ __('avenants.add_service') }}</x-ui.button>
                </fieldset>

                <x-ui.field :label="__('avenants.fields.clause')" for="av-clause" error="clause" :hint="__('avenants.fields.clause_hint')">
                    <x-ui.textarea id="av-clause" wire:model="clause" rows="4" maxlength="3000" />
                </x-ui.field>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="avenant-form" icon="check" loading="enregistrer">{{ __('avenants.save_draft') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endif

    {{-- Validation manuelle --}}
    <x-ui.modal wire:model="showAppliquer" :title="__('avenants.apply_title')" icon="check-badge" tone="warning" width="max-w-lg">
        <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('avenants.apply_text') }}</p>
        @foreach ($this->avertissements as $msg)
            <p class="mt-3 flex gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-100" role="alert">
                <x-heroicon-o-exclamation-triangle class="size-5 shrink-0" aria-hidden="true" />{{ $msg }}
            </p>
        @endforeach
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button icon="check-badge" wire:click="appliquer" loading="appliquer">{{ __('avenants.apply_confirm') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Envoi pour signature électronique --}}
    <x-ui.modal wire:model="showSignature" :title="__('avenants.send_title')" icon="pencil-square" width="max-w-lg">
        <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('avenants.send_text', ['jours' => config('citywork.signature.lien_jours')]) }}</p>
        <x-ui.field class="mt-4" :label="__('signatures.send_email')" for="av-sig-email" error="signatureEmail" required>
            <x-ui.input id="av-sig-email" type="email" wire:model="signatureEmail" maxlength="190" />
        </x-ui.field>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button icon="paper-airplane" wire:click="envoyerSignature" loading="envoyerSignature">{{ __('signatures.send') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
