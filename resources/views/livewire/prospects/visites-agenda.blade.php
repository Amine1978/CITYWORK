<div>
    <x-ui.page-header :title="__('prospects.visites.title')" :description="__('prospects.visites.description')" icon="calendar-days">
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="view-columns" :href="route('prospects.index')" wire:navigate>{{ __('prospects.title') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 xl:grid-cols-4">
        <div class="min-w-0 xl:col-span-3">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <x-ui.button variant="secondary" size="icon" icon="chevron-left" wire:click="decaler(-1)" :aria-label="__('prospects.visites.semaine_precedente')" />
                    <x-ui.button variant="secondary" size="sm" wire:click="aujourdhui">{{ __('prospects.visites.cette_semaine') }}</x-ui.button>
                    <x-ui.button variant="secondary" size="icon" icon="chevron-right" wire:click="decaler(1)" :aria-label="__('prospects.visites.semaine_suivante')" />
                    <h2 class="ml-2 text-base font-semibold text-ink dark:text-white" aria-live="polite">{{ __('prospects.visites.semaine_du', ['du' => $lundi->format('d/m'), 'au' => $dimanche->format('d/m/Y')]) }}</h2>
                </div>
                <x-ui.select wire:model.live="conseiller" class="sm:w-56" :aria-label="__('prospects.fields.conseiller_id')">
                    <option value="">{{ __('prospects.all_conseillers') }}</option>
                    @foreach ($this->conseillers as $u)
                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                    @endforeach
                </x-ui.select>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6">
                @foreach ($jours as $jour)
                    @php $duJour = $visites[$jour->toDateString()] ?? collect(); @endphp
                    <section wire:key="jour-{{ $jour->toDateString() }}" @class(['rounded-2xl p-3', 'bg-primary-50 ring-1 ring-primary-200 dark:bg-primary-400/8 dark:ring-primary-400/20' => $jour->isToday(), 'bg-slate-100/80 dark:bg-white/4' => ! $jour->isToday()])>
                        <h3 class="mb-2 text-sm font-semibold text-ink capitalize dark:text-white">{{ $jour->translatedFormat('l j') }}</h3>
                        <ul class="space-y-2" role="list">
                            @forelse ($duJour as $v)
                                <li wire:key="v-{{ $v->id }}">
                                    <a href="{{ route('prospects.show', $v->prospect_id) }}" wire:navigate @class([
                                        'block rounded-xl bg-white p-2.5 text-sm shadow-xs ring-1 transition hover:shadow-md dark:bg-[#132a30]',
                                        'ring-sky-200 dark:ring-sky-400/20' => $v->statut === 'prevue',
                                        'ring-emerald-200 opacity-80 dark:ring-emerald-400/20' => $v->statut === 'faite',
                                        'ring-red-200 opacity-80 dark:ring-red-400/20' => $v->statut === 'absent',
                                    ])>
                                        <span class="font-mono text-xs font-semibold text-primary-700 dark:text-primary-300">{{ $v->debut->setTimezone('Africa/Tunis')->format('H:i') }}–{{ $v->fin()->setTimezone('Africa/Tunis')->format('H:i') }}</span>
                                        <span class="block truncate font-semibold text-ink dark:text-white">{{ $v->prospect->societe ?: $v->prospect->nom }}</span>
                                        <span class="block truncate text-xs text-ink-muted dark:text-slate-400">{{ $v->conseiller?->name ?? __('prospects.sans_conseiller') }} · {{ __('prospects.visites.statuts.'.$v->statut) }}</span>
                                    </a>
                                </li>
                            @empty
                                <li class="py-3 text-center text-xs text-ink-muted dark:text-slate-500">—</li>
                            @endforelse
                        </ul>
                    </section>
                @endforeach
            </div>
            @if (($visites[$dimanche->toDateString()] ?? collect())->isNotEmpty())
                <p class="mt-3 text-sm text-ink-muted dark:text-slate-400">{{ trans_choice('prospects.visites.dimanche', count($visites[$dimanche->toDateString()]), ['count' => count($visites[$dimanche->toDateString()])]) }}</p>
            @endif
        </div>

        <x-ui.card :title="__('prospects.taches.a_faire')" :description="__('prospects.taches.a_faire_hint')" class="xl:col-span-1">
            <ul class="space-y-2" role="list">
                @forelse ($taches as $t)
                    <li wire:key="t-{{ $t->id }}" class="flex items-start gap-3 rounded-xl p-2 hover:bg-slate-50 dark:hover:bg-white/4">
                        <input type="checkbox" id="agenda-tache-{{ $t->id }}" wire:click="basculerTache({{ $t->id }})" aria-label="{{ __('prospects.taches.marquer_faite', ['tache' => $t->contenu]) }}"
                            class="mt-0.5 size-4.5 rounded-md border-slate-300 text-primary-600 focus:ring-primary-500/30 dark:border-white/20 dark:bg-white/5">
                        <div class="min-w-0 text-sm">
                            <a href="{{ route('prospects.show', $t->prospect_id) }}" wire:navigate class="block truncate font-semibold text-ink hover:text-primary-700 dark:text-white dark:hover:text-primary-300">{{ $t->prospect->libelle() }}</a>
                            <span class="block text-ink dark:text-slate-200">{{ $t->contenu }}</span>
                            <span @class(['text-xs', 'font-semibold text-red-700 dark:text-red-300' => $t->enRetard(), 'text-ink-muted dark:text-slate-400' => ! $t->enRetard()])>{{ $t->echeance?->setTimezone('Africa/Tunis')->format('d/m H:i') }}</span>
                        </div>
                    </li>
                @empty
                    <li><x-ui.empty-state :title="__('prospects.taches.rien')" illustration="desk" class="py-6" /></li>
                @endforelse
            </ul>
        </x-ui.card>
    </div>
</div>
