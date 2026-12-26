<div>
    <x-ui.page-header :title="__('prospects.title')" :description="__('prospects.description')" icon="user-plus">
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="calendar-days" :href="route('prospects.visites')" wire:navigate>{{ __('prospects.visites.title') }}</x-ui.button>
            <x-ui.button variant="secondary" icon="arrow-up-tray" wire:click="ouvrirImport">{{ __('prospects.import.button') }}</x-ui.button>
            <x-ui.button icon="plus" wire:click="create">{{ __('prospects.new') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex gap-1 overflow-x-auto rounded-xl bg-slate-100 p-1 sm:inline-flex dark:bg-white/5" role="tablist" aria-label="{{ __('prospects.title') }}">
            @foreach (['tableau' => 'view-columns', 'clos' => 'archive-box', 'stats' => 'chart-pie'] as $key => $icon)
                <button type="button" role="tab" aria-selected="{{ $vue === $key ? 'true' : 'false' }}" wire:click="$set('vue', '{{ $key }}')"
                    @class([
                        'inline-flex flex-1 items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold whitespace-nowrap transition duration-150 sm:flex-none',
                        'bg-white text-ink shadow-sm dark:bg-white/10 dark:text-white' => $vue === $key,
                        'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $vue !== $key,
                    ])>
                    <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-4.5" aria-hidden="true" />{{ __('prospects.vues.'.$key) }}
                </button>
            @endforeach
        </div>
        @if ($this->tachesDuJour() > 0)
            <a href="{{ route('prospects.visites') }}" wire:navigate class="inline-flex items-center gap-2 rounded-xl bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-800 ring-1 ring-amber-200 transition hover:bg-amber-100 dark:bg-amber-400/10 dark:text-amber-200 dark:ring-amber-400/20">
                <x-heroicon-o-bell-alert class="size-4.5" aria-hidden="true" />
                {{ trans_choice('prospects.taches.du_jour', $this->tachesDuJour(), ['count' => $this->tachesDuJour()]) }}
            </a>
        @endif
    </div>

    @if ($vue !== 'stats')
        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <x-ui.input type="search" wire:model.live.debounce.300ms="search" :placeholder="__('prospects.search')" :aria-label="__('prospects.search')" />
            <x-ui.select wire:model.live="source" :aria-label="__('prospects.fields.source')">
                <option value="">{{ __('prospects.all_sources') }}</option>
                @foreach (\App\Models\Prospect::SOURCES as $s)
                    <option value="{{ $s }}">{{ __('prospects.sources.'.$s) }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select wire:model.live="conseiller" :aria-label="__('prospects.fields.conseiller_id')">
                <option value="">{{ __('prospects.all_conseillers') }}</option>
                <option value="aucun">{{ __('prospects.sans_conseiller') }}</option>
                @foreach ($this->conseillers as $u)
                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                @endforeach
            </x-ui.select>
        </div>
    @endif

    @if ($vue === 'tableau')
        {{-- Colonnes par étape : glisser une carte d'une colonne à l'autre, ou utiliser « Déplacer vers ». --}}
        <div class="relative -mx-4 overflow-x-auto px-4 pb-4 sm:-mx-6 sm:px-6"
            x-data="{
                glisse: null,
                deposer(evt, etape) {
                    const liste = evt.currentTarget.querySelector('[data-liste]');
                    if (! this.glisse || ! liste) return;
                    const sous = [...liste.querySelectorAll('[data-carte]')].find(c => c !== this.glisse && evt.clientY < c.getBoundingClientRect().top + c.offsetHeight / 2);
                    liste.insertBefore(this.glisse, sous ?? null);
                    const ordre = [...liste.querySelectorAll('[data-carte]')].map(c => c.dataset.carte);
                    $wire.deplacer(parseInt(this.glisse.dataset.carte), etape, ordre);
                    this.glisse = null;
                },
            }">
            <div class="grid min-w-[1100px] grid-cols-5 gap-4">
                @foreach ($this->colonnes as $etape => $cartes)
                    <section wire:key="col-{{ $etape }}" aria-labelledby="col-titre-{{ $etape }}"
                        class="flex min-h-[24rem] flex-col rounded-2xl bg-slate-100/80 p-3 transition duration-150 dark:bg-white/4"
                        x-on:dragover.prevent="$el.classList.add('ring-2','ring-primary-400/50')"
                        x-on:dragleave="$el.classList.remove('ring-2','ring-primary-400/50')"
                        x-on:drop.prevent="$el.classList.remove('ring-2','ring-primary-400/50'); deposer($event, '{{ $etape }}')">
                        <header class="mb-3 flex items-center justify-between px-1">
                            <h2 id="col-titre-{{ $etape }}" class="flex items-center gap-2 text-sm font-semibold text-ink dark:text-white">
                                <span @class(['size-2.5 rounded-full', 'bg-slate-400' => $etape === 'nouveau', 'bg-primary-500' => $etape === 'contacte', 'bg-sky-500' => in_array($etape, ['visite_prevue', 'visite_faite'], true), 'bg-amber-500' => $etape === 'devis_envoye'])></span>
                                {{ __('prospects.etapes.'.$etape) }}
                            </h2>
                            <span class="rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-ink-muted dark:bg-white/10 dark:text-slate-300">{{ $this->totauxColonnes[$etape] ?? 0 }}</span>
                        </header>
                        <ul data-liste class="flex flex-1 flex-col gap-2.5" role="list">
                            @forelse ($cartes as $p)
                                <li wire:key="carte-{{ $p->id }}" data-carte="{{ $p->id }}" draggable="true"
                                    x-on:dragstart="glisse = $el; $el.classList.add('opacity-60')" x-on:dragend="$el.classList.remove('opacity-60')"
                                    class="group cursor-grab rounded-xl bg-white p-3 shadow-xs ring-1 ring-slate-200/80 transition duration-150 hover:shadow-md active:cursor-grabbing dark:bg-[#132a30] dark:ring-white/8">
                                    <div class="flex items-start justify-between gap-2">
                                        <a href="{{ route('prospects.show', $p) }}" wire:navigate class="min-w-0 font-semibold text-ink hover:text-primary-700 dark:text-white dark:hover:text-primary-300">
                                            <span class="block truncate">{{ $p->societe ?: $p->nom }}</span>
                                            @if ($p->societe)<span class="block truncate text-xs font-normal text-ink-muted dark:text-slate-400">{{ $p->nom }}</span>@endif
                                        </a>
                                        <x-ui.dropdown width="w-52">
                                            <x-slot:trigger>
                                                <button type="button" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-ink dark:hover:bg-white/8" aria-label="{{ __('prospects.deplacer_vers', ['nom' => $p->libelle()]) }}">
                                                    <x-heroicon-o-arrows-right-left class="size-4" aria-hidden="true" />
                                                </button>
                                            </x-slot:trigger>
                                            <p class="px-3 py-1.5 text-xs font-semibold text-ink-muted uppercase dark:text-slate-400">{{ __('prospects.deplacer') }}</p>
                                            @foreach (\App\Models\Prospect::OUVERTES as $cible)
                                                @if ($cible !== $etape)
                                                    <x-ui.dropdown-item wire:click="deplacer({{ $p->id }}, '{{ $cible }}', [])">{{ __('prospects.etapes.'.$cible) }}</x-ui.dropdown-item>
                                                @endif
                                            @endforeach
                                        </x-ui.dropdown>
                                    </div>
                                    <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                        <x-ui.badge color="neutral">{{ $p->sourceLabel() }}</x-ui.badge>
                                        @if ($p->formule)<x-ui.badge color="primary">{{ $p->formule->nom }}</x-ui.badge>@endif
                                    </div>
                                    <div class="mt-2 flex items-center justify-between gap-2 text-xs text-ink-muted dark:text-slate-400">
                                        <span class="flex items-center gap-1.5">
                                            @if ($p->prochaine_visite)
                                                <x-heroicon-o-calendar class="size-3.5" aria-hidden="true" />{{ \Carbon\CarbonImmutable::parse($p->prochaine_visite)->format('d/m H:i') }}
                                            @else
                                                <x-heroicon-o-clock class="size-3.5" aria-hidden="true" />{{ $p->created_at->format('d/m/Y') }}
                                            @endif
                                        </span>
                                        <span class="flex items-center gap-1.5">
                                            @if ($p->taches_en_retard_count > 0)
                                                <span class="inline-flex items-center gap-1 rounded-full bg-red-50 px-1.5 py-0.5 font-semibold text-red-700 dark:bg-red-400/10 dark:text-red-300" title="{{ __('prospects.taches.en_retard') }}">
                                                    <x-heroicon-s-bell-alert class="size-3" aria-hidden="true" />{{ $p->taches_en_retard_count }}
                                                    <span class="sr-only">{{ __('prospects.taches.en_retard') }}</span>
                                                </span>
                                            @endif
                                            @if ($p->conseiller)
                                                <span class="flex size-6 items-center justify-center rounded-full bg-primary-100 text-[0.65rem] font-bold text-primary-800 dark:bg-primary-400/15 dark:text-primary-200" title="{{ $p->conseiller->name }}">{{ mb_strtoupper(mb_substr($p->conseiller->name, 0, 1)) }}</span>
                                            @endif
                                        </span>
                                    </div>
                                </li>
                            @empty
                                <li class="rounded-xl border border-dashed border-slate-300 px-3 py-6 text-center text-xs text-ink-muted dark:border-white/10 dark:text-slate-500">{{ __('prospects.colonne_vide') }}</li>
                            @endforelse
                        </ul>
                    </section>
                @endforeach
            </div>
        </div>
        @if ($lienPublic)
            <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-ink-muted dark:text-slate-400">
                <x-heroicon-o-globe-alt class="size-4.5" aria-hidden="true" />{{ __('prospects.lien_public') }}
                <a href="{{ $lienPublic }}" target="_blank" rel="noopener" class="font-mono text-xs text-primary-700 underline dark:text-primary-300">{{ $lienPublic }}</a>
            </p>
        @endif
    @elseif ($vue === 'clos')
        <x-ui.table :paginator="$this->clos">
            <x-slot:head>
                <x-ui.th>{{ __('prospects.columns.prospect') }}</x-ui.th>
                <x-ui.th>{{ __('prospects.fields.source') }}</x-ui.th>
                <x-ui.th>{{ __('prospects.columns.issue') }}</x-ui.th>
                <x-ui.th>{{ __('prospects.columns.detail') }}</x-ui.th>
                <x-ui.th>{{ __('prospects.columns.le') }}</x-ui.th>
            </x-slot:head>
            @forelse ($this->clos as $p)
                <tr wire:key="clos-{{ $p->id }}">
                    <x-ui.td><a href="{{ route('prospects.show', $p) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $p->libelle() }}</a></x-ui.td>
                    <x-ui.td>{{ $p->sourceLabel() }}</x-ui.td>
                    <x-ui.td><x-ui.badge :color="$p->etapeColor()">{{ $p->etapeLabel() }}</x-ui.badge></x-ui.td>
                    <x-ui.td>
                        @if ($p->client)
                            <a href="{{ route('clients.show', $p->client) }}" wire:navigate class="hover:text-primary-700 dark:hover:text-primary-300">{{ $p->client->raison_sociale }} <span class="font-mono text-xs text-ink-muted">{{ $p->client->compte_comptable }}</span></a>
                        @elseif ($p->motif_perte)
                            {{ __('prospects.motifs.'.$p->motif_perte) }}
                        @endif
                    </x-ui.td>
                    <x-ui.td>{{ ($p->gagne_le ?? $p->perdu_le)?->format('d/m/Y') }}</x-ui.td>
                </tr>
            @empty
                <tr><td colspan="5"><x-ui.empty-state :title="__('prospects.clos_vide')" illustration="desk" /></td></tr>
            @endforelse
        </x-ui.table>
    @else
        @php $s = $this->stats; @endphp
        <div class="mb-4 flex justify-end">
            <x-ui.select wire:model.live="periode" class="sm:w-60" :aria-label="__('prospects.stats.periode')">
                @foreach (['3', '6', '12', '24'] as $m)
                    <option value="{{ $m }}">{{ __('prospects.stats.mois', ['count' => $m]) }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['label' => __('prospects.stats.recus'), 'valeur' => $s['total'], 'icon' => 'user-plus'],
                ['label' => __('prospects.stats.taux'), 'valeur' => $s['taux'] !== null ? $s['taux'].' %' : '—', 'icon' => 'trophy'],
                ['label' => __('prospects.stats.delai'), 'valeur' => $s['delai_jours'] !== null ? trans_choice('prospects.stats.jours', $s['delai_jours'], ['count' => $s['delai_jours']]) : '—', 'icon' => 'clock'],
                ['label' => __('prospects.stats.visites'), 'valeur' => $s['visites'].($s['absents'] > 0 ? ' · '.trans_choice('prospects.stats.absents', $s['absents'], ['count' => $s['absents']]) : ''), 'icon' => 'calendar-days'],
            ] as $kpi)
                <x-ui.card>
                    <div class="flex items-center gap-3">
                        <span class="flex size-10 items-center justify-center rounded-xl bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300">
                            <x-dynamic-component :component="'heroicon-o-'.$kpi['icon']" class="size-5" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="text-sm text-ink-muted dark:text-slate-400">{{ $kpi['label'] }}</p>
                            <p class="text-xl font-bold text-ink dark:text-white">{{ $kpi['valeur'] }}</p>
                        </div>
                    </div>
                </x-ui.card>
            @endforeach
        </div>
        <x-ui.card :title="__('prospects.stats.par_source')" :description="__('prospects.stats.par_source_hint')">
            @if ($s['sources'] === [])
                <x-ui.empty-state :title="__('prospects.stats.vide')" illustration="desk" />
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-left text-xs font-semibold text-ink-muted uppercase dark:border-white/10 dark:text-slate-400">
                                <th scope="col" class="py-2 pr-4">{{ __('prospects.fields.source') }}</th>
                                <th scope="col" class="py-2 pr-4 text-right">{{ __('prospects.stats.recus') }}</th>
                                <th scope="col" class="py-2 pr-4 text-right">{{ __('prospects.etapes.gagne') }}</th>
                                <th scope="col" class="py-2 pr-4 text-right">{{ __('prospects.etapes.perdu') }}</th>
                                <th scope="col" class="w-1/3 py-2">{{ __('prospects.stats.taux') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($s['sources'] as $l)
                                <tr class="border-b border-slate-100 last:border-0 dark:border-white/5">
                                    <th scope="row" class="py-2.5 pr-4 text-left font-medium text-ink dark:text-white">{{ __('prospects.sources.'.$l['source']) }}</th>
                                    <td class="py-2.5 pr-4 text-right tabular-nums">{{ $l['total'] }}</td>
                                    <td class="py-2.5 pr-4 text-right tabular-nums text-emerald-700 dark:text-emerald-300">{{ $l['gagnes'] }}</td>
                                    <td class="py-2.5 pr-4 text-right tabular-nums text-red-700 dark:text-red-300">{{ $l['perdus'] }}</td>
                                    <td class="py-2.5">
                                        @if ($l['taux'] !== null)
                                            <div class="flex items-center gap-2">
                                                <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-white/8">
                                                    <div class="h-full rounded-full bg-primary-500" style="width: {{ $l['taux'] }}%"></div>
                                                </div>
                                                <span class="w-12 text-right font-semibold tabular-nums">{{ $l['taux'] }} %</span>
                                            </div>
                                        @else
                                            <span class="text-ink-muted dark:text-slate-500">{{ __('prospects.stats.en_cours') }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.card>
    @endif

    {{-- Nouveau prospect --}}
    <x-ui.drawer wire:model="showDrawer" :title="__('prospects.new')" :description="__('prospects.new_hint')">
        <form wire:submit="save" id="prospect-form" class="space-y-5">
            @include('livewire.prospects.partials.form-champs')
        </form>
        <x-slot:footer>
            <x-ui.button variant="ghost" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="prospect-form" icon="check" loading="save">{{ __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>

    {{-- Import Excel / CSV --}}
    <x-ui.modal wire:model="showImport" :title="__('prospects.import.title')" :description="__('prospects.import.hint')" icon="arrow-up-tray" width="max-w-3xl">
        @if ($apercu === [])
            <form wire:submit="lireImport" id="import-form" class="space-y-4">
                <x-ui.field :label="__('prospects.import.file')" for="import-fichier" error="fichier" :hint="__('prospects.import.colonnes')">
                    <input type="file" id="import-fichier" wire:model="fichier" accept=".xlsx,.xls,.csv,.txt"
                        class="block w-full text-sm text-ink-muted file:mr-3 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:font-semibold file:text-primary-800 dark:text-slate-400 dark:file:bg-primary-400/10 dark:file:text-primary-200">
                </x-ui.field>
            </form>
        @else
            @php
                $nouveaux = count(array_filter($apercu, fn ($l) => $l['etat'] === 'nouveau'));
                $doublons = count(array_filter($apercu, fn ($l) => $l['etat'] === 'doublon'));
                $invalides = count(array_filter($apercu, fn ($l) => $l['etat'] === 'invalide'));
            @endphp
            <p class="mb-3 text-sm text-ink dark:text-slate-200">{{ __('prospects.import.resume', ['nouveaux' => $nouveaux, 'doublons' => $doublons, 'invalides' => $invalides]) }}</p>
            <div class="max-h-80 overflow-auto rounded-xl ring-1 ring-slate-200 dark:ring-white/10">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 bg-slate-50 text-left text-xs font-semibold text-ink-muted uppercase dark:bg-[#18303a] dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-3 py-2">{{ __('prospects.import.ligne') }}</th>
                            <th scope="col" class="px-3 py-2">{{ __('prospects.columns.prospect') }}</th>
                            <th scope="col" class="px-3 py-2">{{ __('prospects.columns.contact') }}</th>
                            <th scope="col" class="px-3 py-2">{{ __('prospects.fields.source') }}</th>
                            <th scope="col" class="px-3 py-2">{{ __('prospects.import.etat') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (array_slice($apercu, 0, 200) as $l)
                            <tr class="border-t border-slate-100 dark:border-white/5">
                                <td class="px-3 py-2 tabular-nums text-ink-muted">{{ $l['ligne'] }}</td>
                                <td class="px-3 py-2">{{ $l['societe'] ? $l['societe'].' ('.$l['nom'].')' : $l['nom'] }}</td>
                                <td class="px-3 py-2 text-xs">{{ $l['email'] }}<br>{{ $l['telephone'] }}</td>
                                <td class="px-3 py-2">{{ __('prospects.sources.'.$l['source']) }}</td>
                                <td class="px-3 py-2">
                                    <x-ui.badge :color="['nouveau' => 'success', 'doublon' => 'warning', 'invalide' => 'danger'][$l['etat']]">{{ __('prospects.import.etats.'.$l['etat']) }}</x-ui.badge>
                                    @if ($l['erreur'])<span class="block text-xs text-red-700 dark:text-red-300">{{ $l['erreur'] }}</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <x-slot:footer>
            <x-ui.button variant="ghost" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            @if ($apercu === [])
                <x-ui.button type="submit" form="import-form" icon="eye" loading="lireImport">{{ __('prospects.import.lire') }}</x-ui.button>
            @else
                <x-ui.button variant="secondary" wire:click="$set('apercu', [])">{{ __('prospects.import.autre') }}</x-ui.button>
                <x-ui.button icon="check" wire:click="confirmerImport" loading="confirmerImport" :disabled="$nouveaux === 0">{{ trans_choice('prospects.import.confirmer', $nouveaux, ['count' => $nouveaux]) }}</x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.modal>
</div>
