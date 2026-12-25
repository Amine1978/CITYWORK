<div @if ($enCours) wire:poll.3s @endif>
    <x-ui.page-header :title="__('sauvegardes.title')" :description="__('sauvegardes.description')" icon="server-stack">
        <x-slot:actions>
            <x-ui.button icon="arrow-down-on-square-stack" wire:click="sauvegarderMaintenant" loading="sauvegarderMaintenant" :disabled="$enCours || ! $aMotDePasse">{{ __('sauvegardes.now') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-parametres.onglets actif="sauvegardes" />

    @if (! $aMotDePasse)
        <p class="mb-5 flex items-start gap-2 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-100" role="alert">
            <x-heroicon-o-key class="mt-0.5 size-5 shrink-0" aria-hidden="true" />{{ __('sauvegardes.password_missing') }}
        </p>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Archives --}}
        <div class="min-w-0 space-y-6 lg:col-span-2">
            @if ($sauvegardes->isEmpty())
                <x-ui.card>
                    <x-ui.empty-state :title="__('sauvegardes.archives.empty')" :description="__('sauvegardes.archives.empty_text')" illustration="desk" />
                </x-ui.card>
            @else
                <x-ui.table :paginator="$sauvegardes">
                    <x-slot:head>
                        <x-ui.th>{{ __('sauvegardes.archives.date') }}</x-ui.th>
                        <x-ui.th>{{ __('sauvegardes.archives.taille') }}</x-ui.th>
                        <x-ui.th>{{ __('sauvegardes.archives.copies') }}</x-ui.th>
                        <x-ui.th>{{ __('sauvegardes.archives.statut') }}</x-ui.th>
                        <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
                    </x-slot:head>
                    @foreach ($sauvegardes as $s)
                        <tr wire:key="s-{{ $s->id }}">
                            <x-ui.td>
                                <div class="font-medium tabular">{{ $s->created_at->timezone('Africa/Tunis')->format('d/m/Y H:i') }}</div>
                                <div class="text-xs text-ink-muted dark:text-slate-400">
                                    {{ __('sauvegardes.declenchements.'.$s->declenchement) }}{{ $s->auteur ? ' · '.__('sauvegardes.archives.par', ['nom' => $s->auteur->name]) : '' }}
                                </div>
                            </x-ui.td>
                            <x-ui.td>
                                <div class="tabular">{{ $s->taille > 0 ? $s->tailleLisible() : '—' }}</div>
                                @if ($s->contenu)
                                    <div class="text-xs text-ink-muted dark:text-slate-400">{{ __('sauvegardes.archives.contenu', ['tables' => $s->contenu['tables'] ?? 0, 'fichiers' => $s->contenu['fichiers'] ?? 0]) }}</div>
                                @endif
                            </x-ui.td>
                            <x-ui.td>
                                <div class="flex flex-wrap gap-1">
                                    @forelse ($s->copies as $c)
                                        <x-ui.badge :color="match ($c->statut) { 'envoyee' => 'success', 'echec' => 'danger', default => 'neutral' }" :title="$c->message ?? __('sauvegardes.copies.'.$c->statut)">{{ $c->destination->nom }}</x-ui.badge>
                                    @empty
                                        <span class="text-xs text-ink-muted dark:text-slate-400">—</span>
                                    @endforelse
                                </div>
                            </x-ui.td>
                            <x-ui.td>
                                <x-ui.badge :color="$s->statutColor()" dot>{{ __('sauvegardes.statuts.'.$s->statut) }}</x-ui.badge>
                                @if ($s->statut === 'echec' && $s->message)
                                    <div class="mt-1 max-w-xs text-xs text-red-700 dark:text-red-300">{{ \Illuminate\Support\Str::limit($s->message, 160) }}</div>
                                @endif
                            </x-ui.td>
                            <x-ui.td align="right">
                                @if ($s->disponible())
                                    <div class="flex justify-end gap-1">
                                        <x-ui.button variant="ghost" size="icon" icon="arrow-down-tray" :href="route('sauvegardes.download', $s)" :aria-label="__('sauvegardes.archives.download')" :title="__('sauvegardes.archives.download')" />
                                        <x-ui.button variant="ghost" size="icon" icon="arrow-path" wire:click="recopier({{ $s->id }})" :aria-label="__('sauvegardes.archives.recopier')" :title="__('sauvegardes.archives.recopier')" />
                                        <x-ui.button variant="ghost" size="icon" icon="trash" wire:click="confirmerSuppression({{ $s->id }})" :aria-label="__('sauvegardes.archives.delete')" :title="__('sauvegardes.archives.delete')" />
                                    </div>
                                @endif
                            </x-ui.td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif

            {{-- Destinations --}}
            <x-ui.card :title="__('sauvegardes.destinations.title')" :description="__('sauvegardes.destinations.description')">
                <x-slot:actions>
                    <x-ui.button variant="secondary" icon="plus" wire:click="nouvelleDestination">{{ __('sauvegardes.destinations.add') }}</x-ui.button>
                </x-slot:actions>
                @if ($destinations->isEmpty())
                    <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('sauvegardes.destinations.empty') }}</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/6">
                        @foreach ($destinations as $d)
                            <li wire:key="d-{{ $d->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-semibold text-ink dark:text-white">{{ $d->nom }}</span>
                                        <x-ui.badge color="neutral">{{ $d->typeLabel() }}</x-ui.badge>
                                        @if (! $d->actif)
                                            <x-ui.badge color="neutral">{{ __('sauvegardes.destinations.inactive') }}</x-ui.badge>
                                        @elseif (! $d->estConnectee())
                                            <x-ui.badge color="warning">{{ __('sauvegardes.destinations.a_connecter') }}</x-ui.badge>
                                        @elseif ($d->dernier_statut === 'echec')
                                            <x-ui.badge color="danger" dot>{{ __('sauvegardes.copies.echec') }}</x-ui.badge>
                                        @elseif ($d->dernier_statut === 'ok')
                                            <x-ui.badge color="success" dot>{{ $d->estOauth() ? __('sauvegardes.destinations.connectee') : 'OK' }}</x-ui.badge>
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-xs text-ink-muted dark:text-slate-400">
                                        {{ $d->derniere_copie_le ? __($d->estPc() ? 'sauvegardes.destinations.derniere_recuperation' : 'sauvegardes.destinations.derniere_copie', ['date' => $d->derniere_copie_le->timezone('Africa/Tunis')->format('d/m/Y H:i')]) : __('sauvegardes.destinations.jamais') }}
                                    </p>
                                    @if ($d->dernier_statut === 'echec' && $d->dernier_message)
                                        <p class="mt-0.5 text-xs text-red-700 dark:text-red-300">{{ $d->dernier_message }}</p>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-1">
                                    @if ($d->estOauth())
                                        <x-ui.button size="sm" :variant="$d->estConnectee() ? 'ghost' : 'primary'" icon="link" :href="route('sauvegardes.connecter', $d)">{{ $d->estConnectee() ? __('sauvegardes.destinations.reconnecter') : __('sauvegardes.destinations.connecter') }}</x-ui.button>
                                    @endif
                                    @if ($d->estPc())
                                        <x-ui.button size="sm" variant="ghost" icon="key" wire:click="nouveauJeton({{ $d->id }})" wire:confirm="{{ __('sauvegardes.pc.text') }}">{{ __('sauvegardes.destinations.nouveau_jeton') }}</x-ui.button>
                                    @elseif ($d->estConnectee())
                                        <x-ui.button size="sm" variant="ghost" icon="signal" wire:click="testerDestination({{ $d->id }})" loading="testerDestination({{ $d->id }})">{{ __('sauvegardes.destinations.tester') }}</x-ui.button>
                                    @endif
                                    <x-ui.dropdown width="w-52" align="right">
                                        <x-slot:trigger>
                                            <x-ui.button variant="ghost" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions')" />
                                        </x-slot:trigger>
                                        <x-ui.dropdown-item icon="pencil-square" wire:click="modifierDestination({{ $d->id }})">{{ __('sauvegardes.destinations.edit') }}</x-ui.dropdown-item>
                                        <x-ui.dropdown-item :icon="$d->actif ? 'pause' : 'play'" wire:click="basculerDestination({{ $d->id }})">{{ $d->actif ? __('sauvegardes.destinations.desactiver') : __('sauvegardes.destinations.activer') }}</x-ui.dropdown-item>
                                        <x-ui.dropdown-item icon="trash" tone="danger" wire:click="supprimerDestination({{ $d->id }})" wire:confirm="{{ __('sauvegardes.destinations.delete_confirm') }}">{{ __('sauvegardes.destinations.delete') }}</x-ui.dropdown-item>
                                    </x-ui.dropdown>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>

        <aside class="min-w-0 space-y-6">
            {{-- État --}}
            <x-ui.card :title="__('sauvegardes.etat.title')">
                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-ink-muted dark:text-slate-400">{{ __('sauvegardes.etat.derniere') }}</dt>
                        <dd class="font-semibold">{{ $derniere ? $derniere->created_at->timezone('Africa/Tunis')->format('d/m/Y H:i').' · '.$derniere->tailleLisible() : __('sauvegardes.etat.aucune') }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted dark:text-slate-400">{{ __('sauvegardes.etat.prochaine') }}</dt>
                        <dd class="font-semibold">{{ ! $aMotDePasse ? __('sauvegardes.etat.bloquee') : ($prochaine ? $prochaine->timezone('Africa/Tunis')->format('d/m/Y H:i') : __('sauvegardes.etat.desactivee')) }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted dark:text-slate-400">{{ __('sauvegardes.etat.mot_de_passe') }}</dt>
                        <dd><x-ui.badge :color="$aMotDePasse ? 'success' : 'warning'" dot>{{ $aMotDePasse ? __('sauvegardes.etat.defini') : __('sauvegardes.etat.non_defini') }}</x-ui.badge></dd>
                    </div>
                </dl>
            </x-ui.card>

            {{-- Réglages --}}
            <x-ui.card :title="__('sauvegardes.reglages.title')">
                <form wire:submit="enregistrerReglages" class="space-y-4">
                    <x-ui.field :label="__('sauvegardes.reglages.frequence')" for="sv-frequence" error="frequence">
                        <x-ui.select id="sv-frequence" wire:model.live="frequence">
                            @foreach (__('sauvegardes.reglages.frequences') as $cle => $label)
                                <option value="{{ $cle }}">{{ $label }}</option>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>
                    @if ($frequence !== 'desactivee')
                        <div class="grid grid-cols-2 gap-3">
                            @if ($frequence === 'hebdomadaire')
                                <x-ui.field :label="__('sauvegardes.reglages.jour')" for="sv-jour" error="jourSemaine">
                                    <x-ui.select id="sv-jour" wire:model="jourSemaine">
                                        @foreach (__('sauvegardes.reglages.jours') as $n => $label)
                                            <option value="{{ $n }}">{{ $label }}</option>
                                        @endforeach
                                    </x-ui.select>
                                </x-ui.field>
                            @endif
                            <x-ui.field :label="__('sauvegardes.reglages.heure')" for="sv-heure" error="heure">
                                <x-ui.input id="sv-heure" type="time" wire:model="heure" />
                            </x-ui.field>
                        </div>
                    @endif
                    <x-ui.field :label="__('sauvegardes.reglages.conservation_locale')" for="sv-locale" error="conservationLocale" :hint="__('sauvegardes.reglages.conservation_locale_hint')">
                        <x-ui.input id="sv-locale" type="number" min="1" max="365" wire:model="conservationLocale" />
                    </x-ui.field>
                    <x-ui.field :label="__('sauvegardes.reglages.conservation_distante')" for="sv-distante" error="conservationDistante" :hint="__('sauvegardes.reglages.conservation_distante_hint')">
                        <x-ui.input id="sv-distante" type="number" min="0" max="3650" wire:model="conservationDistante" />
                    </x-ui.field>
                    <x-ui.checkbox id="sv-cle" wire:model="inclureCle" :label="__('sauvegardes.reglages.inclure_cle')" :description="__('sauvegardes.reglages.inclure_cle_hint')" />
                    <x-ui.field :label="__('sauvegardes.reglages.mot_de_passe')" for="sv-mdp" error="motDePasse" :hint="__('sauvegardes.reglages.mot_de_passe_hint')" :required="! $aMotDePasse">
                        <x-ui.input id="sv-mdp" type="password" wire:model="motDePasse" autocomplete="new-password" />
                    </x-ui.field>
                    <x-ui.field :label="__('sauvegardes.reglages.mot_de_passe_confirmation')" for="sv-mdp2" error="motDePasseConfirmation">
                        <x-ui.input id="sv-mdp2" type="password" wire:model="motDePasseConfirmation" autocomplete="new-password" />
                    </x-ui.field>
                    <x-ui.button type="submit" icon="check" loading="enregistrerReglages" class="w-full justify-center">{{ __('sauvegardes.reglages.save') }}</x-ui.button>
                </form>
            </x-ui.card>
        </aside>
    </div>

    {{-- Destination --}}
    <x-ui.drawer wire:model="showDestination" :title="$destinationId ? __('sauvegardes.destinations.edit') : __('sauvegardes.destinations.new')">
        <form wire:submit="enregistrerDestination" class="space-y-4">
            <x-ui.field :label="__('sauvegardes.champs.type')" for="dst-type" error="type" required>
                <x-ui.select id="dst-type" wire:model.live="type" :disabled="$destinationId !== null">
                    @foreach (\App\Models\SauvegardeDestination::TYPES as $t)
                        <option value="{{ $t }}">{{ __('sauvegardes.types.'.$t) }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
            <p class="rounded-xl bg-slate-50 px-3 py-2.5 text-sm text-ink-muted dark:bg-white/4 dark:text-slate-300">{{ __('sauvegardes.destinations.aide.'.$type) }}</p>
            @if (in_array($type, \App\Models\SauvegardeDestination::OAUTH, true))
                <div class="space-y-1.5">
                    <p class="text-sm font-medium text-ink dark:text-slate-200">{{ __('sauvegardes.destinations.redirection') }}</p>
                    <code class="block rounded-lg bg-slate-100 px-3 py-2 text-xs break-all text-ink dark:bg-white/8 dark:text-slate-200">{{ $redirectionOauth }}</code>
                </div>
            @endif
            <x-ui.field :label="__('sauvegardes.champs.nom')" for="dst-nom" error="nom" required>
                <x-ui.input id="dst-nom" wire:model="nom" maxlength="80" />
            </x-ui.field>
            @foreach (\App\Livewire\Parametres\Sauvegardes::CHAMPS[$type] ?? [] as $champ => $genre)
                @if ($genre === 'case')
                    <x-ui.checkbox id="dst-{{ $champ }}" wire:model="cfg.{{ $champ }}" :label="__('sauvegardes.champs.'.$champ)" />
                @else
                    <x-ui.field :label="__('sauvegardes.champs.'.$champ)" for="dst-{{ $champ }}" error="cfg.{{ $champ }}" :hint="$genre === 'secret' && $destinationId ? __('sauvegardes.destinations.secret_hint') : null">
                        <x-ui.input id="dst-{{ $champ }}" :type="$genre === 'secret' ? 'password' : ($genre === 'nombre' ? 'number' : 'text')" wire:model="cfg.{{ $champ }}" autocomplete="off" />
                    </x-ui.field>
                @endif
            @endforeach
            <x-ui.checkbox id="dst-actif" wire:model="actif" :label="__('sauvegardes.champs.actif')" />
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button variant="secondary" type="button" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" icon="check" loading="enregistrerDestination">{{ __('sauvegardes.destinations.save') }}</x-ui.button>
            </div>
        </form>
    </x-ui.drawer>

    {{-- Jeton d'un PC (affiché une fois) --}}
    @if ($jeton)
        <x-ui.modal wire:model="showJeton" :title="__('sauvegardes.pc.title', ['nom' => $destinations->firstWhere('id', $jetonDestinationId)?->nom])" :description="__('sauvegardes.pc.text')" icon="key" width="max-w-2xl">
            <div class="space-y-4 text-sm">
                <div class="space-y-1.5">
                    <p class="font-medium">{{ __('sauvegardes.pc.jeton') }}</p>
                    <code class="block rounded-lg bg-slate-100 px-3 py-2 text-xs break-all dark:bg-white/8">{{ $jeton }}</code>
                </div>
                <div class="space-y-1.5">
                    <p class="font-medium">{{ __('sauvegardes.pc.url') }}</p>
                    <code class="block rounded-lg bg-slate-100 px-3 py-2 text-xs break-all dark:bg-white/8">{{ $urlRecuperation }}</code>
                </div>
                <div class="space-y-1.5">
                    <p>{{ __('sauvegardes.pc.planifier') }}</p>
                    <code class="block rounded-lg bg-slate-100 px-3 py-2 text-xs break-all dark:bg-white/8">schtasks /Create /TN "CITYWORK sauvegarde" /SC DAILY /ST 09:00 /TR "powershell -NoProfile -ExecutionPolicy Bypass -File %USERPROFILE%\Documents\recuperer-sauvegardes-citywork.ps1"</code>
                </div>
            </div>
            <x-slot:footer>
                <x-ui.button variant="secondary" wire:click="fermerJeton">{{ __('ui.close') }}</x-ui.button>
                <x-ui.button icon="arrow-down-tray" wire:click="telechargerScript">{{ __('sauvegardes.pc.script') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    {{-- Suppression d'une archive du serveur --}}
    @if ($suppression)
        <x-ui.modal wire:model="showSuppression" :title="__('sauvegardes.archives.delete_title', ['fichier' => $suppression->fichier])" :description="__('sauvegardes.archives.delete_text')" icon="trash" tone="danger">
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button variant="danger" icon="trash" wire:click="supprimerArchive" loading="supprimerArchive">{{ __('sauvegardes.archives.delete') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
