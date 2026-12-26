<div>
    <x-ui.page-header :title="__('parametres.title')" :description="__('parametres.description')" icon="cog-6-tooth">
        <x-slot:actions>
            <x-ui.button wire:click="save" icon="check" loading="save">{{ __('ui.save') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-parametres.onglets :actif="$onglet" :erreurs="$ongletsEnErreur" local />

    <form wire:submit="save">
        <div @class(['grid gap-6 xl:grid-cols-[1fr_340px]', 'hidden' => $onglet !== 'centre'])>
            <div class="space-y-6">
            {{-- Identité --}}
            <x-ui.card :title="__('centre.identity')" :description="__('centre.identity_hint')">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.field :label="__('centre.fields.nom')" for="form.nom" required class="sm:col-span-2">
                        <x-ui.input id="form.nom" wire:model="form.nom" maxlength="120" />
                    </x-ui.field>
                    <x-ui.field :label="__('centre.fields.representant_legal')" for="form.representant_legal">
                        <x-ui.input id="form.representant_legal" wire:model="form.representant_legal" maxlength="120" icon="user" />
                    </x-ui.field>
                    <x-ui.field :label="__('centre.fields.matricule_fiscal')" for="form.matricule_fiscal" :hint="__('centre.hints.matricule_fiscal')">
                        <x-ui.input id="form.matricule_fiscal" wire:model="form.matricule_fiscal" maxlength="40" icon="identification" />
                    </x-ui.field>
                    <x-ui.field :label="__('centre.fields.adresse')" for="form.adresse" class="sm:col-span-2">
                        <x-ui.input id="form.adresse" wire:model="form.adresse" maxlength="255" icon="map-pin" />
                    </x-ui.field>
                    <x-ui.field :label="__('centre.fields.telephone')" for="form.telephone">
                        <x-ui.input id="form.telephone" type="tel" wire:model="form.telephone" maxlength="40" icon="phone" />
                    </x-ui.field>
                    <x-ui.field :label="__('centre.fields.email')" for="form.email">
                        <x-ui.input id="form.email" type="email" wire:model="form.email" maxlength="120" icon="envelope" />
                    </x-ui.field>
                    <x-ui.field :label="__('centre.fields.horaires')" for="form.horaires" :hint="__('centre.hints.horaires')" class="sm:col-span-2">
                        <x-ui.input id="form.horaires" wire:model="form.horaires" maxlength="160" icon="clock" />
                    </x-ui.field>
                </div>
            </x-ui.card>

            {{-- Informations libres --}}
            <x-ui.card :title="__('centre.infos')" :description="__('centre.infos_hint')">
                <x-slot:actions>
                    <x-ui.button variant="soft" size="sm" icon="plus" wire:click="addInfo">{{ __('centre.add_info') }}</x-ui.button>
                </x-slot:actions>

                @forelse ($form->infos as $i => $info)
                    <div class="grid gap-3 border-b border-dashed border-slate-200 py-3 first:pt-0 last:border-0 last:pb-0 sm:grid-cols-[200px_1fr_auto] sm:items-start dark:border-white/10" wire:key="info-{{ $i }}">
                        <x-ui.field :label="__('centre.fields.info_cle')" for="form.infos.{{ $i }}.cle">
                            <x-ui.input id="form.infos.{{ $i }}.cle" wire:model="form.infos.{{ $i }}.cle" maxlength="60" :placeholder="__('centre.placeholders.info_cle')" />
                        </x-ui.field>
                        <x-ui.field :label="__('centre.fields.info_valeur')" for="form.infos.{{ $i }}.valeur">
                            <x-ui.input id="form.infos.{{ $i }}.valeur" wire:model="form.infos.{{ $i }}.valeur" maxlength="255" :placeholder="__('centre.placeholders.info_valeur')" />
                        </x-ui.field>
                        <x-ui.button variant="ghost" size="icon" icon="trash" class="sm:mt-7" wire:click="removeInfo({{ $i }})" :aria-label="__('ui.delete')" />
                    </div>
                @empty
                    <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('centre.no_info') }}</p>
                @endforelse
            </x-ui.card>

            {{-- Filiales --}}
            <x-ui.card :title="__('centre.filiales')" :description="__('centre.filiales_hint')">
                <x-slot:actions>
                    <x-ui.button variant="soft" size="sm" icon="plus" wire:click="addFiliale">{{ __('centre.add_filiale') }}</x-ui.button>
                </x-slot:actions>

                @forelse ($form->filiales as $i => $filiale)
                    <div class="mb-4 rounded-xl border border-slate-200 p-4 last:mb-0 dark:border-white/10" wire:key="filiale-{{ $i }}-{{ $filiale['id'] ?? 'new' }}">
                        <div class="mb-3 flex items-center justify-between">
                            <span class="inline-flex items-center gap-2 text-sm font-semibold text-ink dark:text-white">
                                <x-heroicon-o-building-office class="size-4.5 text-primary-600 dark:text-primary-300" aria-hidden="true" />
                                {{ filled($filiale['nom']) ? $filiale['nom'] : __('centre.new_filiale') }}
                            </span>
                            <x-ui.button variant="danger-soft" size="xs" icon="trash" wire:click="removeFiliale({{ $i }})">{{ __('ui.delete') }}</x-ui.button>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-ui.field :label="__('centre.fields.filiale_nom')" for="form.filiales.{{ $i }}.nom" required>
                                <x-ui.input id="form.filiales.{{ $i }}.nom" wire:model.blur="form.filiales.{{ $i }}.nom" maxlength="120" />
                            </x-ui.field>
                            <x-ui.field :label="__('centre.fields.adresse')" for="form.filiales.{{ $i }}.adresse">
                                <x-ui.input id="form.filiales.{{ $i }}.adresse" wire:model="form.filiales.{{ $i }}.adresse" maxlength="255" />
                            </x-ui.field>
                            <x-ui.field :label="__('centre.fields.telephone')" for="form.filiales.{{ $i }}.telephone">
                                <x-ui.input id="form.filiales.{{ $i }}.telephone" type="tel" wire:model="form.filiales.{{ $i }}.telephone" maxlength="40" />
                            </x-ui.field>
                            <x-ui.field :label="__('centre.fields.email')" for="form.filiales.{{ $i }}.email">
                                <x-ui.input id="form.filiales.{{ $i }}.email" type="email" wire:model="form.filiales.{{ $i }}.email" maxlength="120" />
                            </x-ui.field>
                        </div>
                    </div>
                @empty
                    <x-ui.empty-state :title="__('centre.no_filiale')" :description="__('centre.no_filiale_hint')" illustration="desk" class="py-6" />
                @endforelse
            </x-ui.card>
            </div>
            <div class="space-y-6">
            {{-- Signature du représentant (contrats signés électroniquement) --}}
            <x-ui.card :title="__('signatures.centre.title')" :description="__('signatures.centre.description')">
                @if ($signatureCentre)
                    <div class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3 dark:border-white/10">
                        <img src="{{ $signatureCentre }}" alt="{{ __('signatures.centre.title') }}" class="max-h-16 min-w-0 max-w-[160px]">
                        <x-ui.button type="button" variant="ghost" size="sm" class="shrink-0" icon="trash" wire:click="retirerSignature" wire:confirm="{{ __('signatures.centre.remove') }} ?">{{ __('signatures.centre.remove') }}</x-ui.button>
                    </div>
                @else
                    <p class="mb-3 text-sm text-ink-muted dark:text-slate-400">{{ __('signatures.centre.none') }}</p>
                @endif
                <div x-data="signaturePad({ propriete: 'signatureTracee' })" x-on:signature-enregistree.window="effacer()" class="space-y-3">
                    <p class="text-xs font-medium text-ink-muted dark:text-slate-400">{{ __('signatures.centre.draw') }}</p>
                    <div class="relative rounded-xl border-2 border-dashed border-slate-300 bg-white dark:border-white/15" wire:ignore>
                        <canvas x-ref="canvas" class="block h-32 w-full touch-none rounded-xl" role="img" aria-label="{{ __('signatures.centre.draw') }}"></canvas>
                        <button type="button" x-on:click="effacer()" class="absolute top-2 right-2 rounded-md bg-white/90 px-2 py-1 text-xs font-medium text-ink-muted shadow-sm hover:text-ink">{{ __('signatures.page.clear') }}</button>
                    </div>
                    @error('signatureTracee')<p class="text-sm text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
                    @error('signatureFichier')<p class="text-sm text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
                    <x-ui.button type="button" variant="secondary" class="w-full" icon="check" x-on:click="await exporter(); $wire.enregistrerSignature()" loading="enregistrerSignature">{{ __('signatures.centre.save') }}</x-ui.button>
                    <label class="block text-xs text-ink-muted dark:text-slate-400">
                        {{ __('signatures.centre.upload') }}
                        <input type="file" wire:model="signatureFichier" accept="image/png,image/jpeg" class="mt-1.5 block w-full text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-1.5 file:font-medium file:text-primary-700 dark:file:bg-primary-400/10 dark:file:text-primary-200">
                    </label>
                </div>
            </x-ui.card>

            <div class="rounded-2xl bg-night-700 p-5 text-sm text-night-50 dark:bg-night-800">
                <p class="flex items-center gap-2 font-semibold text-white"><x-heroicon-o-information-circle class="size-5" aria-hidden="true" />{{ __('centre.usage_title') }}</p>
                <p class="mt-1.5 text-night-100/90">{{ __('centre.usage_text') }}</p>
            </div>
            </div>
        </div>

        <div @class(['grid gap-6 xl:grid-cols-2', 'hidden' => $onglet !== 'facturation'])>
            <div class="space-y-6">
            <x-ui.card :title="__('parametres.cards.facturation')" :description="__('parametres.cards.facturation_hint')">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.field :label="__('parametres.fields.tva')" for="parametres.tva" error="parametres.tva" :hint="__('parametres.hints.tva')">
                        <x-ui.input id="parametres.tva" wire:model="parametres.tva" inputmode="decimal" suffix="%" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.timbre')" for="parametres.timbre" error="parametres.timbre" :hint="__('parametres.hints.timbre')">
                        <x-ui.input id="parametres.timbre" wire:model="parametres.timbre" inputmode="decimal" suffix="TND" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.echeance_jours')" for="parametres.echeance_jours" error="parametres.echeance_jours" :hint="__('parametres.hints.echeance_jours')">
                        <x-ui.input id="parametres.echeance_jours" type="number" min="0" max="120" wire:model="parametres.echeance_jours" :suffix="__('centre.days')" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.devis_validite_jours')" for="parametres.devis_validite_jours" error="parametres.devis_validite_jours">
                        <x-ui.input id="parametres.devis_validite_jours" type="number" min="1" max="365" wire:model="parametres.devis_validite_jours" :suffix="__('centre.days')" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.compte_client_prefixe')" for="parametres.compte_client_prefixe" error="parametres.compte_client_prefixe" :hint="__('parametres.hints.compte_client_prefixe')">
                        <x-ui.input id="parametres.compte_client_prefixe" wire:model="parametres.compte_client_prefixe" inputmode="numeric" maxlength="6" class="font-mono" />
                    </x-ui.field>
                </div>
            </x-ui.card>
            </div>
            <div class="space-y-6">
            {{-- Modèle de facture --}}
            <x-ui.card :title="__('centre.modele_facture')" :description="__('centre.modele_facture_hint')">
                <fieldset class="space-y-3">
                    <legend class="sr-only">{{ __('centre.modele_facture') }}</legend>
                    @foreach (config('citywork.modeles_facture') as $modele)
                        <label class="flex cursor-pointer items-center gap-4 rounded-xl border p-3 transition duration-150 has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50/60 has-[:checked]:ring-2 has-[:checked]:ring-primary-500/20 dark:border-white/10 dark:has-[:checked]:bg-primary-400/10 {{ $form->modele_facture === $modele ? '' : 'border-slate-200 hover:border-slate-300' }}">
                            <input type="radio" name="modele_facture" value="{{ $modele }}" wire:model.live="form.modele_facture" class="sr-only">
                            @include('partials.invoice-thumb', ['modele' => $modele])
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-ink dark:text-white">{{ __('centre.modeles.'.$modele.'.name') }}</span>
                                <span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('centre.modeles.'.$modele.'.description') }}</span>
                            </span>
                        </label>
                    @endforeach
                </fieldset>
                <label class="mt-4 flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-white/10">
                    <input type="checkbox" wire:model="form.facturation_memoire" class="mt-0.5 size-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                    <span>
                        <span class="block font-semibold text-ink dark:text-white">{{ __('factures.memoire.setting') }}</span>
                        <span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('factures.memoire.setting_hint') }}</span>
                    </span>
                </label>
            </x-ui.card>
            </div>
        </div>

        <div @class(['grid gap-6 xl:grid-cols-2', 'hidden' => $onglet !== 'contrats'])>
            <x-ui.card :title="__('parametres.cards.contrats')" :description="__('parametres.cards.contrats_hint')">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.field :label="__('parametres.fields.alerte_renouvellement_jours')" for="parametres.alerte_renouvellement_jours" error="parametres.alerte_renouvellement_jours" :hint="__('parametres.hints.alerte_renouvellement_jours')">
                        <x-ui.input id="parametres.alerte_renouvellement_jours" type="number" min="1" max="365" wire:model="parametres.alerte_renouvellement_jours" :suffix="__('centre.days')" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.preavis_mois')" for="parametres.preavis_mois" error="parametres.preavis_mois" :hint="__('parametres.hints.preavis_mois')">
                        <x-ui.input id="parametres.preavis_mois" type="number" min="0" max="12" wire:model="parametres.preavis_mois" :suffix="__('parametres.months')" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.ville')" for="parametres.ville" error="parametres.ville" :hint="__('parametres.hints.ville')">
                        <x-ui.input id="parametres.ville" wire:model="parametres.ville" maxlength="60" icon="map-pin" />
                    </x-ui.field>
                </div>
            </x-ui.card>
            <x-ui.card :title="__('parametres.cards.signature')" :description="__('parametres.cards.signature_hint')">
                <div class="grid gap-5 sm:grid-cols-3">
                    <x-ui.field :label="__('parametres.fields.signature_lien_jours')" for="parametres.signature_lien_jours" error="parametres.signature_lien_jours">
                        <x-ui.input id="parametres.signature_lien_jours" type="number" min="1" max="90" wire:model="parametres.signature_lien_jours" :suffix="__('centre.days')" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.signature_code_minutes')" for="parametres.signature_code_minutes" error="parametres.signature_code_minutes">
                        <x-ui.input id="parametres.signature_code_minutes" type="number" min="2" max="60" wire:model="parametres.signature_code_minutes" suffix="min" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.signature_code_tentatives')" for="parametres.signature_code_tentatives" error="parametres.signature_code_tentatives">
                        <x-ui.input id="parametres.signature_code_tentatives" type="number" min="1" max="10" wire:model="parametres.signature_code_tentatives" />
                    </x-ui.field>
                </div>
            </x-ui.card>
        </div>

        <div @class(['grid gap-6 xl:grid-cols-[1fr_380px]', 'hidden' => $onglet !== 'dossier'])>
            <livewire:parametres.pieces-catalogue />
            <x-ui.card :title="__('parametres.cards.dossier')" :description="__('parametres.cards.dossier_hint')">
                <div class="space-y-4">
                    <x-ui.field :label="__('parametres.fields.dossier_alerte_jours')" for="parametres.dossier_alerte_jours" error="parametres.dossier_alerte_jours" :hint="__('parametres.hints.dossier_alerte_jours')">
                        <x-ui.input id="parametres.dossier_alerte_jours" type="number" min="1" max="180" wire:model="parametres.dossier_alerte_jours" :suffix="__('centre.days')" />
                    </x-ui.field>
                    <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-white/10">
                        <input type="checkbox" wire:model="parametres.dossier_relance_automatique" class="mt-0.5 size-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                        <span>
                            <span class="block font-semibold text-ink dark:text-white">{{ __('parametres.fields.dossier_relance_automatique') }}</span>
                            <span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('parametres.hints.dossier_relance_automatique') }}</span>
                        </span>
                    </label>
                    <x-ui.field :label="__('parametres.fields.dossier_relance_jours')" for="parametres.dossier_relance_jours" error="parametres.dossier_relance_jours" :hint="__('parametres.hints.dossier_relance_jours')">
                        <x-ui.input id="parametres.dossier_relance_jours" type="number" min="1" max="90" wire:model="parametres.dossier_relance_jours" :suffix="__('centre.days')" />
                    </x-ui.field>
                </div>
            </x-ui.card>
        </div>

        <div @class(['grid gap-6 xl:grid-cols-2', 'hidden' => $onglet !== 'reservations'])>
            <x-ui.card :title="__('parametres.cards.salles')" :description="__('parametres.cards.salles_hint')">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.field :label="__('parametres.fields.matin_debut')" for="parametres.matin_debut" error="parametres.matin_debut">
                        <x-ui.input id="parametres.matin_debut" type="time" wire:model="parametres.matin_debut" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.matin_fin')" for="parametres.matin_fin" error="parametres.matin_fin">
                        <x-ui.input id="parametres.matin_fin" type="time" wire:model="parametres.matin_fin" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.apres_midi_debut')" for="parametres.apres_midi_debut" error="parametres.apres_midi_debut">
                        <x-ui.input id="parametres.apres_midi_debut" type="time" wire:model="parametres.apres_midi_debut" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.apres_midi_fin')" for="parametres.apres_midi_fin" error="parametres.apres_midi_fin">
                        <x-ui.input id="parametres.apres_midi_fin" type="time" wire:model="parametres.apres_midi_fin" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.salles_horizon_jours')" for="parametres.salles_horizon_jours" error="parametres.salles_horizon_jours" :hint="__('parametres.hints.salles_horizon_jours')">
                        <x-ui.input id="parametres.salles_horizon_jours" type="number" min="7" max="730" wire:model="parametres.salles_horizon_jours" :suffix="__('centre.days')" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.salles_periode_max_jours')" for="parametres.salles_periode_max_jours" error="parametres.salles_periode_max_jours" :hint="__('parametres.hints.salles_periode_max_jours')">
                        <x-ui.input id="parametres.salles_periode_max_jours" type="number" min="1" max="366" wire:model="parametres.salles_periode_max_jours" :suffix="__('centre.days')" />
                    </x-ui.field>
                </div>
            </x-ui.card>
            {{-- Coworking flex --}}
            <x-ui.card :title="__('parametres.cards.flex')" :description="__('parametres.cards.flex_hint')">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.field :label="__('parametres.fields.flex_places')" for="parametres.flex_places" error="parametres.flex_places" :hint="__('parametres.hints.flex_places')">
                        <x-ui.input id="parametres.flex_places" type="number" min="0" max="1000" wire:model="parametres.flex_places" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.flex_rappel_jours')" for="parametres.flex_rappel_jours" error="parametres.flex_rappel_jours" :hint="__('parametres.hints.flex_rappel_jours')">
                        <x-ui.input id="parametres.flex_rappel_jours" type="number" min="1" max="90" wire:model="parametres.flex_rappel_jours" :suffix="__('centre.days')" />
                    </x-ui.field>
                </div>
            </x-ui.card>
            {{-- Annulation des réservations --}}
            <x-ui.card :title="__('annulations.rules_title')" :description="__('annulations.rules_text')">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('centre.fields.annulation_salle_heures')" for="form.annulation_salle_heures" :hint="__('centre.hints.annulation_salle_heures')">
                        <x-ui.input id="form.annulation_salle_heures" type="number" min="0" max="720" wire:model="form.annulation_salle_heures" suffix="h" />
                    </x-ui.field>
                    <x-ui.field :label="__('centre.fields.annulation_salle_taux')" for="form.annulation_salle_taux" :hint="__('centre.hints.annulation_salle_taux')">
                        <x-ui.input id="form.annulation_salle_taux" type="number" min="0" max="100" wire:model="form.annulation_salle_taux" suffix="%" />
                    </x-ui.field>
                    <x-ui.field :label="__('centre.fields.annulation_bureau_jours')" for="form.annulation_bureau_jours" :hint="__('centre.hints.annulation_bureau_jours')">
                        <x-ui.input id="form.annulation_bureau_jours" type="number" min="0" max="365" wire:model="form.annulation_bureau_jours" :suffix="__('centre.days')" />
                    </x-ui.field>
                    <x-ui.field :label="__('centre.fields.annulation_bureau_taux')" for="form.annulation_bureau_taux" :hint="__('centre.hints.annulation_bureau_taux')">
                        <x-ui.input id="form.annulation_bureau_taux" type="number" min="0" max="100" wire:model="form.annulation_bureau_taux" suffix="%" />
                    </x-ui.field>
                </div>
            </x-ui.card>
        </div>

        <div @class(['grid gap-6 xl:grid-cols-2', 'hidden' => $onglet !== 'relances'])>
            <x-ui.card :title="__('parametres.cards.avis')" :description="__('parametres.cards.avis_hint')">
                <div class="space-y-4">
                <div class="rounded-xl border border-slate-200 p-3 text-sm dark:border-white/10">
                    <label class="flex items-start gap-3">
                        <input type="checkbox" wire:model="form.avis_automatique" class="mt-0.5 size-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                        <span>
                            <span class="block font-semibold text-ink dark:text-white">{{ __('centre.fields.avis_automatique') }}</span>
                            <span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('centre.hints.avis_automatique') }}</span>
                        </span>
                    </label>
                    <x-ui.field class="mt-3" :label="__('centre.fields.avis_jours_avant')" for="form.avis_jours_avant" :hint="__('centre.hints.avis_jours_avant')">
                        <x-ui.input id="form.avis_jours_avant" type="number" min="1" max="28" wire:model="form.avis_jours_avant" :suffix="__('centre.days')" />
                    </x-ui.field>
                </div>
                    <div class="sm:max-w-[50%]">
                    <x-ui.field :label="__('parametres.fields.avis_heure')" for="parametres.avis_heure" error="parametres.avis_heure" :hint="__('parametres.hints.avis_heure')">
                        <x-ui.input id="parametres.avis_heure" type="time" wire:model="parametres.avis_heure" />
                    </x-ui.field>
                    </div>
                </div>
            </x-ui.card>
            <x-ui.card :title="__('parametres.cards.relances')" :description="__('parametres.cards.relances_hint')">
                <label class="mb-4 flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-white/10">
                    <input type="checkbox" wire:model="parametres.relances_automatique" class="mt-0.5 size-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                    <span>
                        <span class="block font-semibold text-ink dark:text-white">{{ __('parametres.fields.relances_automatique') }}</span>
                        <span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('parametres.hints.relances_automatique') }}</span>
                    </span>
                </label>
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.field :label="__('parametres.fields.relances_intervalle_jours')" for="parametres.relances_intervalle_jours" error="parametres.relances_intervalle_jours" :hint="__('parametres.hints.relances_intervalle_jours')">
                        <x-ui.input id="parametres.relances_intervalle_jours" type="number" min="1" max="60" wire:model="parametres.relances_intervalle_jours" :suffix="__('centre.days')" />
                    </x-ui.field>
                    <x-ui.field :label="__('parametres.fields.relances_heure')" for="parametres.relances_heure" error="parametres.relances_heure">
                        <x-ui.input id="parametres.relances_heure" type="time" wire:model="parametres.relances_heure" />
                    </x-ui.field>
                </div>
            </x-ui.card>
        </div>

        <div @class(['grid gap-6 xl:grid-cols-2', 'hidden' => $onglet !== 'tresorerie'])>
            {{-- Trésorerie --}}
            <x-ui.card :title="__('centre.tresorerie')">
                <x-ui.field :label="__('centre.fields.cheque_retard_jours')" for="form.cheque_retard_jours" :hint="__('centre.hints.cheque_retard_jours')">
                    <x-ui.input id="form.cheque_retard_jours" type="number" min="1" max="90" wire:model="form.cheque_retard_jours" :suffix="__('centre.days')" />
                </x-ui.field>
            </x-ui.card>
            {{-- Retenue à la source --}}
            <x-ui.card :title="__('centre.retenues_title')" :description="__('centre.retenues_text')">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('centre.fields.retenues_ttc')" for="form.retenues_ttc" error="form.retenues_ttc" :hint="__('centre.hints.retenues')">
                        <x-ui.input id="form.retenues_ttc" wire:model="form.retenues_ttc" suffix="%" />
                    </x-ui.field>
                    <x-ui.field :label="__('centre.fields.retenues_tva')" for="form.retenues_tva" error="form.retenues_tva" :hint="__('centre.hints.retenues')">
                        <x-ui.input id="form.retenues_tva" wire:model="form.retenues_tva" suffix="%" />
                    </x-ui.field>
                </div>
            </x-ui.card>
            {{-- Paiement en ligne --}}
            <x-ui.card :title="__('paiements.settings.title')" :description="__('paiements.settings.description')" class="xl:col-span-2">
                <div class="grid gap-4 lg:grid-cols-3">
                    <label class="flex gap-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-white/10">
                        <input type="checkbox" wire:model="parametres.paiement_actif" class="mt-0.5 size-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                        <span><span class="block font-semibold text-ink dark:text-white">{{ __('paiements.settings.actif') }}</span>
                            <span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('paiements.settings.actif_hint') }}</span></span>
                    </label>
                    <label class="flex gap-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-white/10">
                        <input type="checkbox" wire:model="parametres.paiement_lien_emails" class="mt-0.5 size-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                        <span><span class="block font-semibold text-ink dark:text-white">{{ __('paiements.settings.lien_emails') }}</span>
                            <span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('paiements.settings.lien_emails_hint') }}</span></span>
                    </label>
                    <x-ui.field :label="__('paiements.settings.validite')" for="parametres.paiement_validite_jours" error="parametres.paiement_validite_jours">
                        <x-ui.input id="parametres.paiement_validite_jours" type="number" min="1" max="90" wire:model="parametres.paiement_validite_jours" :suffix="__('centre.days')" />
                    </x-ui.field>
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-3 text-sm">
                    <span class="text-ink-muted dark:text-slate-400">{{ __('paiements.settings.provider') }}</span>
                    <x-ui.badge :color="$paiement['nom'] === 'simulation' ? 'warning' : ($paiement['pret'] ? 'success' : 'danger')">{{ __('paiements.providers.'.$paiement['nom']) }}{{ $paiement['nom'] !== 'simulation' && ! $paiement['pret'] ? ' · '.__('paiements.settings.not_configured') : '' }}</x-ui.badge>
                </div>
                <p class="mt-2 text-xs text-ink-muted dark:text-slate-400">{{ __('paiements.settings.env_hint') }}</p>
            </x-ui.card>
        </div>

        <div @class(['grid gap-6 xl:grid-cols-2', 'hidden' => $onglet !== 'direction'])>
            <x-ui.card :title="__('parametres.cards.direction')" :description="__('parametres.cards.direction_hint')">
                <label class="mb-4 flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-white/10">
                    <input type="checkbox" wire:model="parametres.rapport_direction_actif" class="mt-0.5 size-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                    <span>
                        <span class="block font-semibold text-ink dark:text-white">{{ __('parametres.fields.rapport_direction_actif') }}</span>
                        <span class="block text-xs text-ink-muted dark:text-slate-400">{{ __('parametres.hints.rapport_direction_actif') }}</span>
                    </span>
                </label>
                <div class="space-y-5">
                    <x-ui.field :label="__('parametres.fields.rapport_direction_destinataires')" for="parametres.rapport_direction_destinataires" error="parametres.rapport_direction_destinataires" :hint="__('parametres.hints.rapport_direction_destinataires')">
                        <x-ui.textarea id="parametres.rapport_direction_destinataires" wire:model="parametres.rapport_direction_destinataires" rows="4" />
                    </x-ui.field>
                    <x-ui.field class="sm:max-w-[50%]" :label="__('parametres.fields.rapport_direction_heure')" for="parametres.rapport_direction_heure" error="parametres.rapport_direction_heure">
                        <x-ui.input id="parametres.rapport_direction_heure" type="time" wire:model="parametres.rapport_direction_heure" />
                    </x-ui.field>
                </div>
            </x-ui.card>
        </div>

        <div @class(['grid gap-6 xl:grid-cols-2', 'hidden' => $onglet !== 'messagerie'])>
            {{-- Envoi des e-mails --}}
            <x-ui.card :title="__('messagerie.title')" :description="__('messagerie.description')">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('messagerie.fields.hote') }}</dt><dd class="truncate font-medium">{{ $mail['hote'] ?? $mail['mailer'] }}@if ($mail['port']):{{ $mail['port'] }}@endif</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('messagerie.fields.securite') }}</dt><dd class="font-medium">{{ $mail['chiffrement'] }} · {{ $mail['identifiant'] ? __('messagerie.auth_on') : __('messagerie.auth_off') }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('messagerie.fields.expediteur') }}</dt><dd class="truncate font-medium">{{ $mail['expediteur'] }}</dd></div>
                </dl>
                <p @class(['mt-3 flex gap-2 rounded-xl px-3 py-2 text-xs',
                    'bg-amber-50 text-amber-800 dark:bg-amber-400/10 dark:text-amber-200' => $mail['mode_test'],
                    'bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-200' => ! $mail['mode_test']])>
                    <x-dynamic-component :component="'heroicon-o-'.($mail['mode_test'] ? 'beaker' : 'check-circle')" class="size-4 shrink-0" aria-hidden="true" />
                    {{ $mail['mode_test'] ? __('messagerie.test_mode') : __('messagerie.live_mode') }}
                </p>
                <div class="mt-4 space-y-3">
                    <x-ui.field :label="__('messagerie.fields.destinataire')" for="testDestinataire" error="testDestinataire">
                        <x-ui.input id="testDestinataire" type="email" wire:model="testDestinataire" x-on:keydown.enter.prevent="$wire.envoyerTest()" autocomplete="email" />
                    </x-ui.field>
                    <x-ui.button type="button" variant="secondary" class="w-full" icon="paper-airplane" wire:click="envoyerTest" loading="envoyerTest">{{ __('messagerie.send_test') }}</x-ui.button>
                </div>
            </x-ui.card>
            <x-ui.card :title="__('parametres.cards.elfatoora')" :description="__('parametres.cards.elfatoora_hint')">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('parametres.elfatoora.etat') }}</dt><dd class="font-medium">{{ $elfatoora['actif'] ? __('parametres.elfatoora.actif') : __('parametres.elfatoora.inactif') }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('parametres.elfatoora.mode') }}</dt><dd class="font-medium">{{ __('parametres.elfatoora.modes.'.$elfatoora['mode']) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('parametres.elfatoora.identifiants') }}</dt><dd class="font-medium">{{ $elfatoora['identifiants'] ? __('parametres.elfatoora.renseignes') : __('parametres.elfatoora.absents') }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-muted dark:text-slate-400">{{ __('parametres.elfatoora.certificat') }}</dt><dd class="font-medium">{{ $elfatoora['certificat'] ? __('parametres.elfatoora.renseignes') : __('parametres.elfatoora.absents') }}</dd></div>
                </dl>
                <p class="mt-3 text-xs text-ink-muted dark:text-slate-400">{{ __('parametres.env_hint') }}</p>
            </x-ui.card>
            <x-ui.card :title="__('parametres.cards.mobile')" :description="__('parametres.cards.mobile_hint')">
                <dl class="space-y-2 text-sm">
                    @foreach ($mobile as $canal => [$f, $pret])
                        <div class="flex justify-between gap-3">
                            <dt class="text-ink-muted dark:text-slate-400">{{ __('courrier.avis.canal.'.$canal) }}</dt>
                            <dd><x-ui.badge :color="$f === 'simulation' ? 'warning' : ($pret ? 'success' : 'danger')">{{ __('courrier.envois.fournisseurs.'.$f) }}{{ $f !== 'simulation' && ! $pret ? ' · '.__('courrier.envois.not_configured') : '' }}</x-ui.badge></dd>
                        </div>
                    @endforeach
                </dl>
                <p class="mt-3 text-xs text-ink-muted dark:text-slate-400">{{ __('parametres.mobile_env_hint') }}</p>
                @can(\App\Enums\Permission::CourrierVoir->value)
                    <x-ui.button variant="ghost" size="sm" icon="chat-bubble-left-right" class="mt-3" :href="route('courrier.envois')" wire:navigate>{{ __('courrier.envois.link') }}</x-ui.button>
                @endcan
            </x-ui.card>
        </div>

        <div @class(['mt-6 flex justify-end', 'hidden' => $onglet === 'messagerie'])>
            <x-ui.button type="submit" size="lg" icon="check" loading="save">{{ __('ui.save') }}</x-ui.button>
        </div>
    </form>
</div>
