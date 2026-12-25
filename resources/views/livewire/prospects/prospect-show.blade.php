<div>
    <a href="{{ route('prospects.index') }}" wire:navigate class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-muted hover:text-primary-700 dark:text-slate-400 dark:hover:text-primary-300">
        <x-heroicon-m-arrow-left class="size-4" aria-hidden="true" />{{ __('prospects.back') }}
    </a>

    <x-ui.page-header :title="$prospect->societe ?: $prospect->nom" :description="$prospect->societe ? $prospect->nom : null" icon="user-plus">
        <x-slot:actions>
            <x-ui.badge :color="$prospect->etapeColor()" dot>{{ $prospect->etapeLabel() }}</x-ui.badge>
            @if ($prospect->estOuvert())
                <x-ui.button variant="secondary" icon="calendar-days" wire:click="nouvelleVisite">{{ __('prospects.visites.planifier') }}</x-ui.button>
                @if ($canDevis)
                    <x-ui.button variant="secondary" icon="document-text" :href="route('devis.index', ['prospect' => $prospect->id])" wire:navigate>{{ __('prospects.creer_devis') }}</x-ui.button>
                @endif
                @if ($canClient)
                    <x-ui.button icon="check-badge" :href="route('clients.index', ['prospect' => $prospect->id])" wire:navigate>{{ __('prospects.convertir') }}</x-ui.button>
                @endif
                <x-ui.button variant="danger-soft" icon="x-circle" wire:click="$set('showPerte', true)">{{ __('prospects.perte.button') }}</x-ui.button>
            @elseif ($prospect->etape === 'perdu')
                <x-ui.button variant="secondary" icon="arrow-uturn-left" wire:click="rouvrir">{{ __('prospects.rouvrir') }}</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if ($prospect->etape === 'gagne' && $prospect->client)
        <p class="mb-4 flex items-center gap-2 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:bg-emerald-400/10 dark:text-emerald-100">
            <x-heroicon-o-check-badge class="size-5 shrink-0" aria-hidden="true" />
            <span>{{ __('prospects.devenu_client', ['date' => $prospect->gagne_le?->format('d/m/Y')]) }}
                <a href="{{ route('clients.show', $prospect->client) }}" wire:navigate class="font-semibold underline">{{ $prospect->client->raison_sociale }} ({{ $prospect->client->compte_comptable }})</a></span>
        </p>
    @elseif ($prospect->etape === 'perdu')
        <p class="mb-4 flex items-center gap-2 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-900 dark:bg-red-400/10 dark:text-red-100">
            <x-heroicon-o-x-circle class="size-5 shrink-0" aria-hidden="true" />
            <span>{{ __('prospects.perdu_le', ['date' => $prospect->perdu_le?->format('d/m/Y'), 'motif' => __('prospects.motifs.'.$prospect->motif_perte)]) }}{{ $prospect->commentaire_perte ? ' — '.$prospect->commentaire_perte : '' }}</span>
        </p>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-6 xl:col-span-1">
            <x-ui.card :title="__('prospects.fiche')">
                <x-slot:actions>
                    <x-ui.button variant="ghost" size="sm" icon="pencil-square" wire:click="editer">{{ __('ui.edit') }}</x-ui.button>
                </x-slot:actions>
                <dl class="space-y-3 text-sm">
                    @foreach ([
                        'email' => $prospect->email ? '<a class="text-primary-700 underline dark:text-primary-300" href="mailto:'.e($prospect->email).'">'.e($prospect->email).'</a>' : null,
                        'telephone' => $prospect->telephone ? '<a class="text-primary-700 underline dark:text-primary-300" href="tel:'.e(preg_replace('/[^0-9+]/', '', $prospect->telephone)).'">'.e($prospect->telephone).'</a>' : null,
                        'source' => e($prospect->sourceLabel()),
                        'conseiller_id' => e($prospect->conseiller?->name ?? __('prospects.sans_conseiller')),
                        'formule_id' => e($prospect->formule?->nom ?? __('prospects.formule_indefinie')),
                        'postes' => $prospect->postes ? e((string) $prospect->postes) : null,
                        'date_souhaitee' => $prospect->date_souhaitee ? e($prospect->date_souhaitee->format('d/m/Y')) : null,
                        'budget' => $prospect->budget ? e($prospect->budget->format()).' '.e(__('prospects.par_mois_ht')) : null,
                        'created_at' => e($prospect->created_at->setTimezone('Africa/Tunis')->format('d/m/Y H:i')),
                    ] as $champ => $valeur)
                        @if ($valeur !== null)
                            <div class="flex justify-between gap-4">
                                <dt class="text-ink-muted dark:text-slate-400">{{ __('prospects.fields.'.$champ) }}</dt>
                                <dd class="text-right font-medium text-ink dark:text-slate-100">{!! $valeur !!}</dd>
                            </div>
                        @endif
                    @endforeach
                </dl>
                @if ($prospect->besoin)
                    <p class="mt-4 rounded-xl bg-slate-50 p-3 text-sm whitespace-pre-line text-ink dark:bg-white/4 dark:text-slate-200">{{ $prospect->besoin }}</p>
                @endif
                @if ($canDelete)
                    <div class="mt-4 border-t border-slate-100 pt-3 dark:border-white/8">
                        <x-ui.button variant="ghost" size="sm" icon="trash" class="text-red-700 dark:text-red-300" wire:click="$set('showSuppression', true)">{{ __('prospects.delete') }}</x-ui.button>
                    </div>
                @endif
            </x-ui.card>

            {{-- Tâches de relance --}}
            <x-ui.card :title="__('prospects.taches.title')" :description="__('prospects.taches.hint')">
                <ul class="space-y-2" role="list">
                    @forelse ($taches as $t)
                        <li wire:key="tache-{{ $t->id }}" class="flex items-start gap-3 rounded-xl p-2 hover:bg-slate-50 dark:hover:bg-white/4">
                            <input type="checkbox" id="tache-{{ $t->id }}" @checked($t->faite_le !== null) wire:click="basculerTache({{ $t->id }})"
                                class="mt-0.5 size-4.5 rounded-md border-slate-300 text-primary-600 focus:ring-primary-500/30 dark:border-white/20 dark:bg-white/5">
                            <label for="tache-{{ $t->id }}" class="min-w-0 flex-1 text-sm">
                                <span @class(['block', 'text-ink-muted line-through dark:text-slate-500' => $t->faite_le !== null, 'font-medium text-ink dark:text-slate-100' => $t->faite_le === null])>{{ $t->contenu }}</span>
                                <span @class(['text-xs', 'font-semibold text-red-700 dark:text-red-300' => $t->enRetard(), 'text-ink-muted dark:text-slate-400' => ! $t->enRetard()])>
                                    {{ $t->echeance?->setTimezone('Africa/Tunis')->format('d/m/Y H:i') }}{{ $t->enRetard() ? ' · '.__('prospects.taches.en_retard') : '' }}
                                </span>
                            </label>
                        </li>
                    @empty
                        <li class="text-sm text-ink-muted dark:text-slate-400">{{ __('prospects.taches.vide') }}</li>
                    @endforelse
                </ul>
                @if ($prospect->estOuvert())
                    <form wire:submit="ajouterTache" class="mt-4 space-y-3 border-t border-slate-100 pt-4 dark:border-white/8">
                        <x-ui.field :label="__('prospects.taches.contenu')" for="tache-contenu" error="tacheContenu">
                            <x-ui.input id="tache-contenu" wire:model="tacheContenu" maxlength="255" :placeholder="__('prospects.taches.placeholder')" />
                        </x-ui.field>
                        <div class="flex items-end gap-2">
                            <x-ui.field :label="__('prospects.taches.echeance')" for="tache-echeance" error="tacheEcheance" class="flex-1">
                                <x-ui.input type="datetime-local" id="tache-echeance" wire:model="tacheEcheance" />
                            </x-ui.field>
                            <x-ui.button type="submit" variant="soft" icon="plus" loading="ajouterTache">{{ __('prospects.taches.ajouter') }}</x-ui.button>
                        </div>
                    </form>
                @endif
            </x-ui.card>
        </div>

        <div class="min-w-0 space-y-6 xl:col-span-2">
            {{-- Visites --}}
            <x-ui.card :title="__('prospects.visites.title')">
                @if ($prospect->visites->isEmpty())
                    <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('prospects.visites.vide') }}</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/6" role="list">
                        @foreach ($prospect->visites as $v)
                            <li wire:key="visite-{{ $v->id }}" class="flex flex-wrap items-start justify-between gap-3 py-3">
                                <div class="min-w-0">
                                    <p class="font-semibold text-ink dark:text-white">{{ $v->debut->setTimezone('Africa/Tunis')->translatedFormat('l j F Y · H\hi') }}</p>
                                    <p class="text-sm text-ink-muted dark:text-slate-400">
                                        {{ trans_choice('prospects.mail.minutes', $v->duree_minutes, ['count' => $v->duree_minutes]) }}
                                        @if ($v->conseiller) · {{ $v->conseiller->name }}@endif
                                        @if ($v->confirmation_envoyee_le) · {{ __('prospects.visites.confirmee') }}@endif
                                        @if ($v->rappel_envoye_le) · {{ __('prospects.visites.rappel_envoye') }}@endif
                                    </p>
                                    @if ($v->compte_rendu)
                                        <p class="mt-2 rounded-lg bg-slate-50 p-2 text-sm whitespace-pre-line dark:bg-white/4">{{ $v->compte_rendu }}</p>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-ui.badge :color="$v->statutColor()">{{ __('prospects.visites.statuts.'.$v->statut) }}</x-ui.badge>
                                    @if ($v->statut === 'prevue')
                                        <x-ui.button size="xs" icon="clipboard-document-check" wire:click="cloturer({{ $v->id }})">{{ __('prospects.visites.cloturer') }}</x-ui.button>
                                        <x-ui.button size="xs" variant="secondary" icon="pencil" wire:click="modifierVisite({{ $v->id }})">{{ __('prospects.visites.deplacer') }}</x-ui.button>
                                        <x-ui.button size="xs" variant="ghost" icon="x-mark" wire:click="annulerVisite({{ $v->id }})" wire:confirm="{{ __('prospects.visites.confirm_annuler') }}">{{ __('prospects.visites.annuler') }}</x-ui.button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>

            {{-- Devis --}}
            @if ($prospect->devis->isNotEmpty())
                <x-ui.card :title="__('prospects.devis_title')">
                    <ul class="divide-y divide-slate-100 dark:divide-white/6" role="list">
                        @foreach ($prospect->devis as $d)
                            @php $etatDevis = $d->etat(); @endphp
                            <li wire:key="devis-{{ $d->id }}" class="flex flex-wrap items-center justify-between gap-3 py-2.5 text-sm">
                                <a href="{{ route('devis.show', $d) }}" wire:navigate class="font-mono font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ $d->numero }}</a>
                                <span class="text-ink-muted dark:text-slate-400">{{ $d->date->format('d/m/Y') }} · {{ __('devis.valid_until', ['date' => $d->valable_jusqu_au->format('d/m/Y')]) }}</span>
                                <span class="font-semibold tabular-nums">{{ $d->net->format() }}</span>
                                <x-ui.badge :color="$etatDevis->color()" dot>{{ $etatDevis->label() }}</x-ui.badge>
                            </li>
                        @endforeach
                    </ul>
                    @if ($canClient)
                        <p class="mt-3 text-sm text-ink-muted dark:text-slate-400">{{ __('prospects.devis_accepte') }}</p>
                    @endif
                </x-ui.card>
            @endif

            {{-- Historique --}}
            <x-ui.card :title="__('prospects.activites.title')">
                <form wire:submit="noter" class="mb-5 space-y-3">
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('prospects.activites.type') }}">
                        @foreach (['note' => 'pencil', 'appel' => 'phone', 'email' => 'envelope'] as $type => $icon)
                            <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-medium transition has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50 has-[:checked]:text-primary-800 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/40 dark:border-white/10 dark:has-[:checked]:bg-primary-400/10 dark:has-[:checked]:text-primary-200">
                                <input type="radio" wire:model="noteType" value="{{ $type }}" class="sr-only">
                                <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-4" aria-hidden="true" />{{ __('prospects.activites.types.'.$type) }}
                            </label>
                        @endforeach
                    </div>
                    <x-ui.field :label="__('prospects.activites.contenu')" for="note-contenu" error="noteContenu">
                        <x-ui.textarea id="note-contenu" wire:model="noteContenu" rows="2" />
                    </x-ui.field>
                    <div class="flex justify-end">
                        <x-ui.button type="submit" variant="soft" icon="plus" loading="noter">{{ __('prospects.activites.ajouter') }}</x-ui.button>
                    </div>
                </form>
                <ol class="relative space-y-4 border-l border-slate-200 pl-5 dark:border-white/10" role="list">
                    @foreach ($historique as $a)
                        <li wire:key="act-{{ $a->id }}" class="relative">
                            <span class="absolute top-1 -left-[1.6rem] flex size-3 items-center justify-center rounded-full bg-white ring-2 ring-primary-400 dark:bg-[#0d1a1d]"></span>
                            <p class="text-xs text-ink-muted dark:text-slate-400">
                                <span class="font-semibold text-ink dark:text-slate-200">{{ __('prospects.activites.types.'.$a->type) }}</span>
                                · {{ $a->created_at->setTimezone('Africa/Tunis')->format('d/m/Y H:i') }}
                                @if ($a->auteur) · {{ $a->auteur->name }}@endif
                            </p>
                            <p class="mt-0.5 text-sm whitespace-pre-line text-ink dark:text-slate-100">{{ $a->contenu }}</p>
                        </li>
                    @endforeach
                </ol>
            </x-ui.card>
        </div>
    </div>

    {{-- Modifier la fiche --}}
    <x-ui.drawer wire:model="showEdit" :title="__('prospects.edit')">
        <form wire:submit="enregistrer" id="prospect-edit" class="space-y-5">
            @include('livewire.prospects.partials.form-champs')
        </form>
        <x-slot:footer>
            <x-ui.button variant="ghost" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="prospect-edit" icon="check" loading="enregistrer">{{ __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>

    {{-- Planifier ou déplacer une visite --}}
    <x-ui.modal wire:model="showVisite" :title="$visiteId ? __('prospects.visites.deplacer') : __('prospects.visites.planifier')" icon="calendar-days" width="max-w-lg">
        <form wire:submit="enregistrerVisite" id="visite-form" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field :label="__('prospects.visites.fields.visiteDate')" for="visite-date" error="visiteDate" required>
                    <x-ui.input type="date" id="visite-date" wire:model="visiteDate" min="{{ today()->toDateString() }}" />
                </x-ui.field>
                <x-ui.field :label="__('prospects.visites.fields.visiteHeure')" for="visite-heure" error="visiteHeure" required>
                    <x-ui.input type="time" id="visite-heure" wire:model="visiteHeure" step="900" />
                </x-ui.field>
                <x-ui.field :label="__('prospects.visites.fields.visiteDuree')" for="visite-duree" error="visiteDuree">
                    <x-ui.select id="visite-duree" wire:model="visiteDuree">
                        @foreach (['15', '30', '45', '60', '90'] as $m)
                            <option value="{{ $m }}">{{ trans_choice('prospects.mail.minutes', (int) $m, ['count' => $m]) }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('prospects.visites.fields.visiteConseiller')" for="visite-conseiller" error="visiteConseiller">
                    <x-ui.select id="visite-conseiller" wire:model="visiteConseiller">
                        <option value="">{{ __('prospects.sans_conseiller') }}</option>
                        @foreach ($this->conseillers as $u)
                            <option value="{{ $u->id }}">{{ $u->name }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
            </div>
            @if ($prospect->email)
                <x-ui.checkbox id="visite-confirmer" wire:model="visiteConfirmer" :label="$visiteId ? __('prospects.visites.prevenir') : __('prospects.visites.confirmer')" :description="__('prospects.visites.confirmer_hint', ['email' => $prospect->email])" />
            @else
                <p class="text-sm text-amber-800 dark:text-amber-200">{{ __('prospects.visites.sans_email') }}</p>
            @endif
        </form>
        <x-slot:footer>
            <x-ui.button variant="ghost" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="visite-form" icon="check" loading="enregistrerVisite">{{ __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Après la visite --}}
    <x-ui.modal wire:model="showCloture" :title="__('prospects.visites.cloturer')" icon="clipboard-document-check" width="max-w-lg">
        <form wire:submit="enregistrerCloture" id="cloture-form" class="space-y-4">
            <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="{{ __('prospects.visites.issue') }}">
                @foreach (['faite' => 'check-circle', 'absent' => 'user-minus'] as $st => $icon)
                    <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-slate-200 px-3 py-3 text-sm font-medium transition has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50 has-[:checked]:text-primary-800 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary-500/40 dark:border-white/10 dark:has-[:checked]:bg-primary-400/10 dark:has-[:checked]:text-primary-200">
                        <input type="radio" wire:model.live="clotureStatut" value="{{ $st }}" class="sr-only">
                        <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-5" aria-hidden="true" />{{ __('prospects.visites.statuts.'.$st) }}
                    </label>
                @endforeach
            </div>
            <x-ui.field :label="__('prospects.visites.compte_rendu')" for="compte-rendu" error="compteRendu" :required="$clotureStatut === 'faite'" :hint="__('prospects.visites.compte_rendu_hint')">
                <x-ui.textarea id="compte-rendu" wire:model="compteRendu" rows="5" />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="ghost" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="cloture-form" icon="check" loading="enregistrerCloture">{{ __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Perdu --}}
    <x-ui.modal wire:model="showPerte" :title="__('prospects.perte.title')" :description="__('prospects.perte.hint')" icon="x-circle" tone="danger">
        <form wire:submit="perdre" id="perte-form" class="space-y-4">
            <x-ui.field :label="__('prospects.perte.motif')" for="perte-motif" error="motifPerte" required>
                <x-ui.select id="perte-motif" wire:model="motifPerte">
                    <option value="">{{ __('prospects.perte.choisir') }}</option>
                    @foreach (\App\Models\Prospect::MOTIFS_PERTE as $m)
                        <option value="{{ $m }}">{{ __('prospects.motifs.'.$m) }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
            <x-ui.field :label="__('prospects.perte.commentaire')" for="perte-commentaire" error="commentairePerte">
                <x-ui.input id="perte-commentaire" wire:model="commentairePerte" maxlength="255" />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="ghost" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="perte-form" variant="danger" loading="perdre">{{ __('prospects.perte.button') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    @if ($canDelete)
        <x-ui.modal wire:model="showSuppression" :title="__('prospects.delete')" :description="__('prospects.delete_hint')" icon="trash" tone="danger">
            <x-slot:footer>
                <x-ui.button variant="ghost" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button variant="danger" wire:click="supprimer" loading="supprimer">{{ __('prospects.delete') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
