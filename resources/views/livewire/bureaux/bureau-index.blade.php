@php $stats = $this->stats; @endphp
<div>
    <x-ui.page-header :title="__('bureaux.title')" :description="__('bureaux.description')" icon="building-office-2">
        @if ($canManage)
            <x-slot:actions>
                <x-ui.button variant="secondary" icon="cog-6-tooth" wire:click="gererBureaux">{{ __('bureaux.manage') }}</x-ui.button>
                <x-ui.button icon="plus" wire:click="nouvelleReservation" :disabled="$stats['total'] === 0">{{ __('bureaux.new_reservation') }}</x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    {{-- Indicateurs à la date de situation --}}
    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div class="card col-span-2 flex flex-col justify-center gap-1.5 p-4 lg:col-span-1">
            <label for="situation" class="text-sm font-medium text-ink-muted dark:text-slate-400">{{ __('bureaux.situation_at') }}</label>
            <div class="flex items-center gap-2">
                <x-ui.input id="situation" type="date" :value="$situation->toDateString()" wire:key="situation-{{ $situation->toDateString() }}" x-on:change="$event.target.value && $wire.set('date', $event.target.value)" />
                @if ($date !== '')
                    <x-ui.button variant="ghost" size="icon" icon="arrow-uturn-left" wire:click="$set('date', '')" :aria-label="__('bureaux.today')" :title="__('bureaux.today')" />
                @endif
            </div>
        </div>
        <x-ui.stat :label="__('bureaux.stats.total')" :value="$stats['total']" icon="building-office-2" tone="night" />
        <x-ui.stat :label="__('bureaux.stats.occupied')" :value="$stats['occupes']" icon="user-group" tone="amber" />
        <x-ui.stat :label="__('bureaux.stats.free')" :value="$stats['vides']" icon="sparkles" tone="success" />
        <x-ui.stat :label="__('bureaux.stats.rate')" :value="$stats['taux'].' %'" icon="chart-pie" tone="primary" />
    </div>

    {{-- Onglets --}}
    <div class="mb-4 flex gap-1 overflow-x-auto rounded-xl bg-slate-100 p-1 sm:inline-flex dark:bg-white/5" role="tablist" aria-label="{{ __('bureaux.views_label') }}">
        @foreach (['plan' => 'squares-2x2', 'frise' => 'chart-bar', 'reservations' => 'list-bullet'] as $key => $icon)
            <button type="button" role="tab" aria-selected="{{ $vue === $key ? 'true' : 'false' }}" wire:click="$set('vue', '{{ $key }}')"
                @class([
                    'inline-flex flex-1 items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold whitespace-nowrap transition duration-150 sm:flex-none',
                    'bg-white text-ink shadow-sm dark:bg-white/10 dark:text-white' => $vue === $key,
                    'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $vue !== $key,
                ])>
                <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-4.5" aria-hidden="true" />{{ __('bureaux.views.'.$key) }}
            </button>
        @endforeach
    </div>

    @if ($stats['total'] === 0)
        <div class="card">
            <x-ui.empty-state :title="__('bureaux.empty_title')" :description="__('bureaux.empty_text')">
                @if ($canManage)
                    <x-ui.button icon="plus" wire:click="gererBureaux">{{ __('bureaux.add_first') }}</x-ui.button>
                @endif
            </x-ui.empty-state>
        </div>
    @elseif ($vue === 'plan')
        {{-- Plan : une tuile par bureau --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4" wire:loading.class="opacity-60" wire:target="date">
            @foreach ($this->bureaux as $bureau)
                @php
                    $actuelle = $bureau->occupations->first(fn ($o) => $o->couvre($situation));
                    $prochaine = $bureau->occupations->first(fn ($o) => $o->du->greaterThan($situation));
                @endphp
                <article wire:key="tile-{{ $bureau->id }}" @class([
                    'relative flex flex-col overflow-hidden rounded-[var(--radius-card)] border p-5 shadow-[var(--shadow-soft)] transition duration-200 hover:-translate-y-0.5 hover:shadow-[var(--shadow-lift)]',
                    'border-amber-200 bg-amber-50/80 dark:border-amber-400/25 dark:bg-amber-400/8' => $actuelle,
                    'border-emerald-200 bg-emerald-50/70 dark:border-emerald-400/25 dark:bg-emerald-400/8' => ! $actuelle,
                ])>
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <span @class([
                                'flex size-10 items-center justify-center rounded-xl',
                                'bg-amber-400/25 text-amber-800 dark:text-amber-200' => $actuelle,
                                'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' => ! $actuelle,
                            ])>
                                <x-heroicon-o-building-office-2 class="size-5" aria-hidden="true" />
                            </span>
                            <h3 class="font-display text-lg font-bold text-ink dark:text-white">{{ $bureau->intitule }}</h3>
                        </div>
                        <x-ui.badge :color="$actuelle ? 'warning' : 'success'" dot>{{ $actuelle ? __('bureaux.occupied') : __('bureaux.free') }}</x-ui.badge>
                    </div>

                    <div class="mt-4 flex-1 text-sm">
                        @if ($actuelle)
                            <a href="{{ route('clients.show', $actuelle->client_id) }}" class="font-semibold text-ink hover:underline dark:text-white">{{ $actuelle->client->raison_sociale }}</a>
                            <p class="mt-0.5 text-ink-muted dark:text-slate-300">{{ __('contrats.period', ['du' => \App\Support\Fmt::date($actuelle->du), 'au' => \App\Support\Fmt::date($actuelle->au)]) }}</p>
                            @if ($actuelle->isContrat())<x-ui.badge color="primary" class="mt-2">{{ __('bureaux.tag_contract') }}</x-ui.badge>@endif
                        @else
                            <p class="text-emerald-800 dark:text-emerald-200">{{ __('bureaux.available_on', ['date' => \App\Support\Fmt::date($situation)]) }}</p>
                        @endif
                    </div>

                    <div class="mt-4 flex items-end justify-between gap-2 border-t border-black/5 pt-3 text-xs dark:border-white/8">
                        <p class="text-ink-muted dark:text-slate-400">
                            <span class="font-medium">{{ __('bureaux.next') }}</span>
                            @if ($prochaine)
                                {{ $prochaine->client->raison_sociale }}, {{ __('bureaux.from', ['date' => \App\Support\Fmt::date($prochaine->du)]) }}
                            @else
                                —
                            @endif
                        </p>
                        @if ($canManage && ! $actuelle)
                            <x-ui.button variant="secondary" size="xs" icon="plus" wire:click="nouvelleReservation({{ $bureau->id }})">{{ __('bureaux.reserve') }}</x-ui.button>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @elseif ($vue === 'frise')
        {{-- Frise mensuelle (Gantt) --}}
        @php
            $debut = $this->moisFrise();
            $jours = $debut->daysInMonth;
            $fin = $debut->endOfMonth()->startOfDay();
            $aujourdhui = today();
            $posAujourdhui = $aujourdhui->format('Y-m') === $debut->format('Y-m') ? (($aujourdhui->day - 0.5) / $jours) * 100 : null;
        @endphp
        <x-ui.card :padding="false">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 dark:border-white/6">
                <div class="flex items-center gap-1">
                    <x-ui.button variant="ghost" size="icon" icon="chevron-left" wire:click="decalerMois(-1)" :aria-label="__('bureaux.prev_month')" />
                    <h2 class="min-w-40 text-center font-semibold capitalize">{{ $debut->translatedFormat('F Y') }}</h2>
                    <x-ui.button variant="ghost" size="icon" icon="chevron-right" wire:click="decalerMois(1)" :aria-label="__('bureaux.next_month')" />
                    @if ($mois !== '')
                        <x-ui.button variant="ghost" size="sm" wire:click="$set('mois', '')">{{ __('bureaux.this_month') }}</x-ui.button>
                    @endif
                </div>
                <div class="flex items-center gap-4 text-xs text-ink-muted dark:text-slate-400">
                    <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded bg-primary-500"></span>{{ __('bureaux.legend_contract') }}</span>
                    <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded bg-amber-400"></span>{{ __('bureaux.legend_manual') }}</span>
                </div>
            </div>
            <div class="overflow-x-auto" wire:loading.class="opacity-60" wire:target="decalerMois,mois">
                <div class="min-w-[860px] p-5">
                    {{-- Jours --}}
                    <div class="flex pb-2 text-[11px] text-ink-muted tabular dark:text-slate-500" aria-hidden="true">
                        <div class="w-36 shrink-0"></div>
                        <div class="relative flex flex-1">
                            @for ($d = 1; $d <= $jours; $d++)
                                @php $jour = $debut->setDay($d); @endphp
                                <span class="flex-1 text-center {{ $jour->isWeekend() ? 'text-slate-400 dark:text-slate-600' : '' }} {{ $jour->isSameDay($aujourdhui) ? 'font-bold text-primary-700 dark:text-primary-300' : '' }}">{{ $d }}</span>
                            @endfor
                        </div>
                    </div>
                    <ul class="space-y-2">
                        @foreach ($this->frise as $bureau)
                            <li wire:key="gantt-{{ $bureau->id }}" class="flex items-center">
                                <div class="w-36 shrink-0 truncate pr-3 text-sm font-semibold">{{ $bureau->intitule }}</div>
                                <div class="relative h-9 flex-1 rounded-lg bg-slate-50 dark:bg-white/3"
                                    style="background-image: repeating-linear-gradient(to right, transparent 0, transparent calc(100% / {{ $jours }} - 1px), rgb(148 163 184 / .18) calc(100% / {{ $jours }} - 1px), rgb(148 163 184 / .18) calc(100% / {{ $jours }}));">
                                    @foreach ($bureau->occupations as $o)
                                        @php
                                            $start = $o->du->lessThan($debut) ? $debut : $o->du;
                                            $end = $o->au->greaterThan($fin) ? $fin : $o->au;
                                            $left = ($start->day - 1) / $jours * 100;
                                            $width = ($start->diffInDays($end) + 1) / $jours * 100;
                                        @endphp
                                        <a href="{{ route('clients.show', $o->client_id) }}" wire:key="bar-{{ $o->id }}"
                                            title="{{ $o->client->raison_sociale }} — {{ __('contrats.period', ['du' => \App\Support\Fmt::date($o->du), 'au' => \App\Support\Fmt::date($o->au)]) }}"
                                            @class([
                                                'absolute inset-y-1 flex items-center overflow-hidden px-2 text-xs font-semibold whitespace-nowrap shadow-sm transition duration-150 hover:brightness-110',
                                                'bg-primary-500 text-white dark:bg-primary-400 dark:text-primary-950' => $o->isContrat(),
                                                'bg-amber-400 text-ink' => ! $o->isContrat(),
                                                'rounded-l-md' => $o->du->greaterThanOrEqualTo($debut),
                                                'rounded-r-md' => $o->au->lessThanOrEqualTo($fin),
                                            ])
                                            style="left: {{ $left }}%; width: {{ $width }}%;">
                                            <span class="truncate">{{ $o->client->raison_sociale }}</span>
                                        </a>
                                    @endforeach
                                    @if ($posAujourdhui !== null)
                                        <span class="pointer-events-none absolute inset-y-0 w-0.5 bg-red-500/70" style="left: {{ $posAujourdhui }}%" aria-hidden="true"></span>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </x-ui.card>
    @else
        {{-- Liste des réservations --}}
        <x-ui.table :paginator="$this->reservations">
            <x-slot:toolbar>
                <div class="w-full sm:w-72">
                    <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('bureaux.search')" :aria-label="__('ui.search')" />
                </div>
                <div class="w-full sm:w-48">
                    <x-ui.select wire:model.live="filtre" :aria-label="__('bureaux.filter')">
                        @foreach (\App\Livewire\Bureaux\BureauIndex::FILTRES as $f)
                            <option value="{{ $f }}">{{ __('bureaux.filters.'.$f) }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
            </x-slot:toolbar>
            <x-slot:head>
                <x-ui.th>{{ __('bureaux.fields.intitule') }}</x-ui.th>
                <x-ui.th>{{ __('contrats.client') }}</x-ui.th>
                <x-ui.th>{{ __('bureaux.reservation_fields.du') }}</x-ui.th>
                <x-ui.th>{{ __('bureaux.reservation_fields.au') }}</x-ui.th>
                <x-ui.th>{{ __('contrats.state') }}</x-ui.th>
                <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
            </x-slot:head>
            @forelse ($this->reservations as $o)
                @php $today = today(); @endphp
                <tr wire:key="resa-{{ $o->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                    <x-ui.td class="font-semibold">{{ $o->bureau->intitule }}</x-ui.td>
                    <x-ui.td><a href="{{ route('clients.show', $o->client_id) }}" class="hover:text-primary-700 dark:hover:text-primary-300">{{ $o->client->raison_sociale }}</a></x-ui.td>
                    <x-ui.td class="whitespace-nowrap tabular">@date($o->du)</x-ui.td>
                    <x-ui.td class="whitespace-nowrap tabular">@date($o->au)</x-ui.td>
                    <x-ui.td class="whitespace-nowrap">
                        @if ($o->couvre($today))
                            <x-ui.badge color="warning" dot>{{ __('bureaux.status.en_cours') }}</x-ui.badge>
                        @elseif ($o->du->greaterThan($today))
                            <x-ui.badge color="info">{{ __('bureaux.status.a_venir') }}</x-ui.badge>
                        @else
                            <x-ui.badge>{{ __('bureaux.status.terminee') }}</x-ui.badge>
                        @endif
                        @if ($o->isContrat())<x-ui.badge color="primary" class="ml-1">{{ __('bureaux.tag_contract') }}</x-ui.badge>@endif
                        @if ($fact = $this->facturationReservations[$o->id] ?? null)
                            <span class="mt-1 flex flex-wrap items-center gap-1" title="{{ __('bureaux.billing_month', ['mois' => \App\Support\Fmt::mois($fact['mois'])]) }}">
                                @include('livewire.factures.partials.statut-facturation', ['pieces' => [$fact['piece']], 'aFacturer' => $fact['piece'] === null])
                            </span>
                        @endif
                    </x-ui.td>
                    <x-ui.td align="right">
                        @if ($canManage && $o->du->greaterThan($today))
                            <x-ui.button variant="ghost" size="sm" icon="x-circle" wire:click="confirmAnnulerBureau({{ $o->id }})">{{ __('annulations.title') }}</x-ui.button>
                        @elseif ($canManage && $o->au->greaterThanOrEqualTo($today))
                            <x-ui.button variant="ghost" size="sm" icon="lock-open" wire:click="confirmLiberer({{ $o->id }})">{{ __('bureaux.release') }}</x-ui.button>
                        @endif
                    </x-ui.td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state :title="__('bureaux.no_reservation')" illustration="search" /></td></tr>
            @endforelse
        </x-ui.table>
    @endif

    @if ($canManage)
        {{-- Tiroir : nouvelle réservation --}}
        <x-ui.drawer wire:model="showResaDrawer" :title="__('bureaux.new_reservation')" :description="__('bureaux.new_reservation_hint')">
            <form id="resa-form" wire:submit="reserver" class="space-y-5">
                <x-ui.field :label="__('bureaux.reservation_fields.client_id')" for="resa.client_id" required>
                    <x-ui.select id="resa.client_id" wire:model="resa.client_id">
                        <option value="">{{ __('bureaux.choose_client') }}</option>
                        @foreach ($this->clients as $c)
                            <option value="{{ $c->id }}">{{ $c->raison_sociale }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('bureaux.reservation_fields.bureau_id')" for="resa.bureau_id" required>
                    <x-ui.select id="resa.bureau_id" wire:model="resa.bureau_id">
                        <option value="">{{ __('bureaux.choose_bureau') }}</option>
                        @foreach ($this->bureaux as $b)
                            <option value="{{ $b->id }}">{{ $b->intitule }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('bureaux.reservation_fields.du')" for="resa.du" required>
                        <x-ui.input id="resa.du" type="date" wire:model="resa.du" />
                    </x-ui.field>
                    <x-ui.field :label="__('bureaux.reservation_fields.au')" for="resa.au" required>
                        <x-ui.input id="resa.au" type="date" wire:model="resa.au" />
                    </x-ui.field>
                </div>
                <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('bureaux.inclusive_hint') }}</p>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="resa-form" icon="check" loading="reserver">{{ __('bureaux.reserve') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>

        {{-- Tiroir : gestion des bureaux --}}
        <x-ui.drawer wire:model="showBureauxDrawer" :title="__('bureaux.manage')" :description="__('bureaux.manage_hint')">
            <form wire:submit="ajouterBureau" class="flex items-start gap-2">
                <div class="flex-1">
                    <x-ui.field :label="__('bureaux.new_bureau')" for="nouveauBureau">
                        <x-ui.input id="nouveauBureau" wire:model="nouveauBureau" maxlength="60" :placeholder="__('bureaux.placeholder')" autocomplete="off" />
                    </x-ui.field>
                </div>
                <x-ui.button type="submit" icon="plus" class="mt-7" loading="ajouterBureau">{{ __('ui.add') }}</x-ui.button>
            </form>

            <ul class="mt-6 divide-y divide-slate-100 border-t border-slate-100 dark:divide-white/6 dark:border-white/6">
                @forelse ($intitules as $id => $intitule)
                    <li wire:key="b-{{ $id }}" class="py-3">
                        <form wire:submit="renommerBureau({{ $id }})" class="flex items-start gap-2">
                            <div class="flex-1">
                                <x-ui.field for="intitules.{{ $id }}">
                                    <x-ui.input id="intitules.{{ $id }}" wire:model="intitules.{{ $id }}" maxlength="60" :aria-label="__('bureaux.fields.intitule')" />
                                </x-ui.field>
                            </div>
                            <x-ui.button type="submit" variant="ghost" size="icon" icon="check" :aria-label="__('bureaux.rename')" :title="__('bureaux.rename')" />
                            <x-ui.button variant="ghost" size="icon" icon="trash" class="text-red-600 dark:text-red-300" wire:click="supprimerBureau({{ $id }})" wire:confirm="{{ __('bureaux.delete_confirm', ['bureau' => $intitule]) }}" :aria-label="__('ui.delete').' — '.$intitule" />
                        </form>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-ink-muted dark:text-slate-400">{{ __('bureaux.empty_title') }}</li>
                @endforelse
            </ul>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.close') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>

        {{-- Annuler une réservation à venir --}}
        <x-ui.modal wire:model="showAnnulerBureau" :title="__('annulations.title')" icon="x-circle" tone="danger">
            @if ($o = $this->annulationBureau)
                <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('annulations.label_bureau', ['bureau' => $o->bureau->intitule, 'du' => \App\Support\Fmt::date($o->du), 'au' => \App\Support\Fmt::date($o->au)]) }} — <span class="font-semibold text-ink dark:text-white">{{ $o->client->raison_sociale }}</span></p>
                @if ($devis = $this->devisAnnulationBureau)
                    @include('livewire.partials.annulation-frais', ['devis' => $devis, 'type' => 'bureau', 'modifiable' => true, 'avertissement' => $o->contrat ? __('annulations.contract_warning', ['formule' => $o->contrat->formule->nom]) : null])
                @endif
            @endif
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.back') }}</x-ui.button>
                <x-ui.button variant="danger" icon="x-circle" wire:click="annulerBureau" loading="annulerBureau" :disabled="! ($this->devisAnnulationBureau?->possible() ?? false)">{{ __('annulations.confirm') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>

        {{-- Libérer --}}
        <x-ui.modal wire:model="showLiberateModal" :title="__('bureaux.release_title')" icon="lock-open">
            @if ($this->liberating)
                @php $l = $this->liberating; @endphp
                <p class="text-sm text-ink-muted dark:text-slate-300">
                    {{ $l->du->lessThan(today())
                        ? __('bureaux.release_text_started', ['bureau' => $l->bureau->intitule, 'client' => $l->client->raison_sociale, 'date' => \App\Support\Fmt::date(today()->subDay())])
                        : __('bureaux.release_text_future', ['bureau' => $l->bureau->intitule, 'client' => $l->client->raison_sociale]) }}
                </p>
            @endif
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="lock-open" wire:click="liberer" loading="liberer">{{ __('bureaux.release') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
