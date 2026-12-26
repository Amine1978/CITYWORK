@php $page = $this->demandes; @endphp
<div>
    <x-ui.page-header :title="__('demandes.title')" :description="__('demandes.description')" icon="wrench-screwdriver">
        <x-slot:actions>
            @if ($canCategories)
                <x-ui.button variant="secondary" icon="adjustments-horizontal" wire:click="ouvrirCategories">{{ __('demandes.categories.button') }}</x-ui.button>
            @endif
            <x-ui.button icon="plus" wire:click="nouvelle">{{ __('demandes.nouvelle') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-ui.stat :label="__('demandes.stats.ouvertes')" :value="(string) $stats['ouvertes']" icon="inbox-stack" tone="primary" />
        <x-ui.stat :label="__('demandes.stats.retard')" :value="(string) $stats['retard']" icon="clock" :tone="$stats['retard'] > 0 ? 'danger' : 'success'" />
        <x-ui.stat :label="__('demandes.stats.delai')" :value="$stats['delai_heures'] === null ? '—' : $stats['delai_heures'].' h'" icon="bolt" tone="night" :hint="__('demandes.stats.delai_hint')" />
        <x-ui.stat :label="__('demandes.stats.note')" :value="$stats['note'] === null ? '—' : number_format($stats['note'], 1, ',', ' ').' / 5'" icon="star" tone="amber" :hint="__('demandes.stats.note_hint', ['count' => $stats['notes']])" />
    </div>

    <div class="mb-4 flex flex-wrap gap-2" role="group" aria-label="{{ __('demandes.fields.statut') }}">
        @foreach (['ouvertes', 'retard', 'resolues', 'fermees', 'toutes'] as $v)
            <button type="button" wire:click="$set('vue', '{{ $v }}')" aria-pressed="{{ $vue === $v ? 'true' : 'false' }}"
                @class(['rounded-full px-3.5 py-1.5 text-sm font-medium transition duration-150',
                    'bg-primary-600 text-white shadow-sm' => $vue === $v,
                    'bg-white text-ink-muted ring-1 ring-slate-200 hover:text-ink dark:bg-white/5 dark:text-slate-300 dark:ring-white/10' => $vue !== $v])>
                {{ __('demandes.vues.'.$v) }}@if ($v === 'retard' && $stats['retard'] > 0) <span class="ml-1 rounded-full bg-red-600 px-1.5 text-xs text-white">{{ $stats['retard'] }}</span>@endif
            </button>
        @endforeach
    </div>

    <x-ui.table :paginator="$page">
        <x-slot:toolbar>
            <div class="w-full sm:w-64">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('demandes.placeholders.recherche')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-52">
                <x-ui.select wire:model.live="categorie" :aria-label="__('demandes.fields.categorie_id')">
                    <option value="">{{ __('demandes.filtres.categorie') }}</option>
                    @foreach ($this->listeCategories as $c)
                        <option value="{{ $c->id }}">{{ $c->nom }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="w-full sm:w-44">
                <x-ui.select wire:model.live="priorite" :aria-label="__('demandes.fields.priorite')">
                    <option value="">{{ __('demandes.filtres.priorite') }}</option>
                    @foreach (\App\Models\DemandeCategorie::PRIORITES as $p)
                        <option value="{{ $p }}">{{ __('demandes.priorites.'.$p) }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <label class="inline-flex items-center gap-2 text-sm text-ink-muted dark:text-slate-300">
                <input type="checkbox" wire:model.live="miennes" class="rounded border-slate-300 text-primary-600 focus:ring-primary-500/30">{{ __('demandes.filtres.miennes') }}
            </label>
        </x-slot:toolbar>
        <x-slot:head>
            <x-ui.th>{{ __('demandes.fields.titre') }}</x-ui.th>
            <x-ui.th class="hidden md:table-cell">{{ __('demandes.fields.client_id') }}</x-ui.th>
            <x-ui.th>{{ __('demandes.fields.priorite') }}</x-ui.th>
            <x-ui.th>{{ __('demandes.fields.statut') }}</x-ui.th>
            <x-ui.th class="hidden lg:table-cell">{{ __('demandes.fields.echeance') }}</x-ui.th>
            <x-ui.th class="hidden xl:table-cell">{{ __('demandes.fields.assignee_id') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>
        @forelse ($page as $d)
            @php $retard = $d->enRetard(); @endphp
            <tr wire:key="dm-{{ $d->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td class="min-w-56">
                    <a href="{{ route('demandes.show', $d) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $d->titre }}</a>
                    <p class="text-xs text-ink-muted dark:text-slate-400"><span class="font-mono">{{ $d->reference() }}</span> · {{ $d->categorie->nom }}@if ($d->lieu) · {{ $d->lieu }}@endif · {{ __('demandes.origine.'.$d->origine) }}</p>
                    <p class="text-xs text-ink-muted md:hidden dark:text-slate-400">{{ $d->client->raison_sociale }}</p>
                </x-ui.td>
                <x-ui.td class="hidden md:table-cell">{{ $d->client->raison_sociale }}</x-ui.td>
                <x-ui.td><x-ui.badge :color="\App\Models\Demande::prioriteColor($d->priorite)">{{ __('demandes.priorites.'.$d->priorite) }}</x-ui.badge></x-ui.td>
                <x-ui.td><x-ui.badge :color="$retard ? 'danger' : $d->statutColor()" dot>{{ $retard ? __('demandes.retard') : $d->statutLabel() }}</x-ui.badge></x-ui.td>
                <x-ui.td class="hidden whitespace-nowrap lg:table-cell">
                    @if ($d->estOuverte())
                        <span @class(['text-sm tabular', 'font-semibold text-red-700 dark:text-red-300' => $retard])>{{ $d->echeance->setTimezone('Africa/Tunis')->format('d/m/Y H:i') }}</span>
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ $retard ? __('demandes.retard_depuis', ['duree' => $d->echeance->diffForHumans(null, true, true)]) : __('demandes.reste', ['duree' => $d->echeance->diffForHumans(null, true, true)]) }}</p>
                    @else
                        <span class="text-sm text-ink-muted dark:text-slate-400">—</span>
                    @endif
                </x-ui.td>
                <x-ui.td class="hidden xl:table-cell">{{ $d->assignee?->name ?? __('demandes.sans_assignee') }}</x-ui.td>
                <x-ui.td align="right">
                    <x-ui.button variant="ghost" size="sm" icon="arrow-right" :href="route('demandes.show', $d)" wire:navigate>{{ __('ui.view') }}</x-ui.button>
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="7"><x-ui.empty-state :title="__('demandes.empty')" :description="__('demandes.empty_hint')" :illustration="$search !== '' ? 'search' : 'desk'" /></td></tr>
        @endforelse
    </x-ui.table>

    {{-- Saisie par l'accueil --}}
    <x-ui.drawer wire:model="showForm" :title="__('demandes.nouvelle')" :description="__('demandes.nouvelle_hint')">
        <form id="demande-form" wire:submit="enregistrer" class="space-y-5">
            <x-ui.field :label="__('demandes.fields.client_id')" for="dm-client" error="client_id" required>
                <x-ui.select id="dm-client" wire:model="client_id">
                    <option value="">{{ __('bureaux.choose_client') }}</option>
                    @foreach ($this->clients as $c)
                        <option value="{{ $c->id }}">{{ $c->raison_sociale }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field :label="__('demandes.fields.categorie_id')" for="dm-categorie" error="categorie_id" required>
                    <x-ui.select id="dm-categorie" wire:model="categorie_id">
                        <option value="">—</option>
                        @foreach ($this->listeCategories->where('actif', true) as $c)
                            <option value="{{ $c->id }}">{{ $c->nom }} ({{ __('demandes.priorites.'.$c->priorite) }}, {{ $c->delaiLisible() }})</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('demandes.fields.priorite')" for="dm-priorite" error="prioriteChoisie">
                    <x-ui.select id="dm-priorite" wire:model="prioriteChoisie">
                        <option value="">{{ __('demandes.priorite_categorie') }}</option>
                        @foreach (\App\Models\DemandeCategorie::PRIORITES as $p)
                            <option value="{{ $p }}">{{ __('demandes.priorites.'.$p) }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
            </div>
            <x-ui.field :label="__('demandes.fields.titre')" for="dm-titre" error="titre" required>
                <x-ui.input id="dm-titre" wire:model="titre" maxlength="150" :placeholder="__('demandes.placeholders.titre')" />
            </x-ui.field>
            <x-ui.field :label="__('demandes.fields.lieu')" for="dm-lieu" error="lieu">
                <x-ui.input id="dm-lieu" wire:model="lieu" maxlength="120" :placeholder="__('demandes.placeholders.lieu')" />
            </x-ui.field>
            <x-ui.field :label="__('demandes.fields.description')" for="dm-description" error="description" required>
                <x-ui.textarea id="dm-description" wire:model="description" rows="5" maxlength="5000" :placeholder="__('demandes.placeholders.description')" />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="demande-form" icon="check" loading="enregistrer">{{ __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>

    {{-- Catégories --}}
    @if ($canCategories)
        <x-ui.drawer wire:model="showCategories" :title="__('demandes.categories.title')" :description="__('demandes.categories.description')" width="max-w-3xl">
            <form id="categories-form" wire:submit="enregistrerCategories" class="space-y-3">
                @foreach ($categories as $id => $c)
                    <div wire:key="cat-{{ $id }}" class="grid items-end gap-2 rounded-xl border border-slate-200 p-3 sm:grid-cols-12 dark:border-white/10">
                        <x-ui.field :label="__('demandes.categories.nom')" for="cat-nom-{{ $id }}" error="categories.{{ $id }}.nom" class="sm:col-span-4">
                            <x-ui.input id="cat-nom-{{ $id }}" wire:model="categories.{{ $id }}.nom" maxlength="80" />
                        </x-ui.field>
                        <x-ui.field :label="__('demandes.fields.priorite')" for="cat-prio-{{ $id }}" class="sm:col-span-2">
                            <x-ui.select id="cat-prio-{{ $id }}" wire:model="categories.{{ $id }}.priorite">
                                @foreach (\App\Models\DemandeCategorie::PRIORITES as $p)
                                    <option value="{{ $p }}">{{ __('demandes.priorites.'.$p) }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>
                        <x-ui.field :label="__('demandes.categories.delai')" for="cat-delai-{{ $id }}" error="categories.{{ $id }}.delai_heures" class="sm:col-span-2">
                            <x-ui.input id="cat-delai-{{ $id }}" type="number" min="1" max="2000" wire:model="categories.{{ $id }}.delai_heures" />
                        </x-ui.field>
                        <x-ui.field :label="__('demandes.categories.service')" for="cat-service-{{ $id }}" class="sm:col-span-3">
                            <x-ui.select id="cat-service-{{ $id }}" wire:model="categories.{{ $id }}.service_id">
                                <option value="">{{ __('demandes.categories.aucun_service') }}</option>
                                @foreach ($services as $s)
                                    <option value="{{ $s->id }}">{{ $s->nom }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>
                        <div class="flex items-center justify-between gap-2 pb-2 sm:col-span-1 sm:flex-col sm:items-end">
                            <label class="inline-flex items-center gap-1.5 text-xs" title="{{ __('demandes.categories.actif') }}">
                                <input type="checkbox" wire:model="categories.{{ $id }}.actif" class="rounded border-slate-300 text-primary-600">{{ __('demandes.categories.actif') }}
                            </label>
                            <button type="button" wire:click="supprimerCategorie({{ $id }})" wire:confirm="{{ __('demandes.categories.supprimer_confirm', ['nom' => $c['nom']]) }}" class="text-red-600 hover:text-red-800 dark:text-red-300" title="{{ __('ui.delete') }}">
                                <x-heroicon-o-trash class="size-4" aria-hidden="true" /><span class="sr-only">{{ __('ui.delete') }} {{ $c['nom'] }}</span>
                            </button>
                        </div>
                    </div>
                @endforeach
            </form>

            <div class="mt-6 grid items-end gap-2 rounded-xl bg-slate-50 p-3 sm:grid-cols-12 dark:bg-white/5">
                <p class="text-sm font-semibold sm:col-span-12">{{ __('demandes.categories.ajouter') }}</p>
                <x-ui.field :label="__('demandes.categories.nom')" for="cat-new-nom" error="nouvelleCategorie.nom" class="sm:col-span-4">
                    <x-ui.input id="cat-new-nom" wire:model="nouvelleCategorie.nom" maxlength="80" />
                </x-ui.field>
                <x-ui.field :label="__('demandes.fields.priorite')" for="cat-new-prio" class="sm:col-span-2">
                    <x-ui.select id="cat-new-prio" wire:model="nouvelleCategorie.priorite">
                        @foreach (\App\Models\DemandeCategorie::PRIORITES as $p)
                            <option value="{{ $p }}">{{ __('demandes.priorites.'.$p) }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('demandes.categories.delai')" for="cat-new-delai" error="nouvelleCategorie.delai_heures" class="sm:col-span-2">
                    <x-ui.input id="cat-new-delai" type="number" min="1" max="2000" wire:model="nouvelleCategorie.delai_heures" />
                </x-ui.field>
                <x-ui.field :label="__('demandes.categories.service')" for="cat-new-service" class="sm:col-span-3">
                    <x-ui.select id="cat-new-service" wire:model="nouvelleCategorie.service_id">
                        <option value="">{{ __('demandes.categories.aucun_service') }}</option>
                        @foreach ($services as $s)
                            <option value="{{ $s->id }}">{{ $s->nom }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <div class="pb-0.5 sm:col-span-1">
                    <x-ui.button variant="secondary" icon="plus" wire:click="ajouterCategorie" class="w-full"><span class="sr-only">{{ __('demandes.categories.ajouter') }}</span></x-ui.button>
                </div>
            </div>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="categories-form" icon="check" loading="enregistrerCategories">{{ __('ui.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endif
</div>
