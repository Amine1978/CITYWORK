@php
    $actives = $this->salles->where('active', true);
    $taux = (int) round($stats['semaine'] * 100 / $stats['capacite']);
@endphp
<div>
    <x-ui.page-header :title="__('salles.title')" :description="__('salles.description')" icon="presentation-chart-bar">
        <x-slot:actions>
            @if ($peutGererSalles)
                <x-ui.button variant="secondary" icon="cog-6-tooth" wire:click="editerSalle">{{ __('salles.new_room') }}</x-ui.button>
            @endif
            @if ($peutFacturer && $stats['a_facturer'] > 0)
                <x-ui.button variant="secondary" icon="document-currency-euro" wire:click="facturerTout" wire:confirm="{{ __('salles.invoice_all_confirm') }}" loading="facturerTout">{{ __('salles.invoice_all') }}</x-ui.button>
            @endif
            @if ($peutReserver && $actives->isNotEmpty())
                <x-ui.button icon="plus" wire:click="nouvelle">{{ __('salles.new_booking') }}</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    {{-- Indicateurs --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <div class="card p-5">
            <p class="text-sm font-medium text-ink-muted dark:text-slate-400">{{ __('salles.stats.today') }}</p>
            <p class="mt-2 font-display text-2xl font-bold">{{ $stats['aujourdhui'] }}</p>
            <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ trans_choice('salles.stats.rooms', $actives->count(), ['count' => $actives->count()]) }}</p>
        </div>
        <div class="card p-5">
            <p class="text-sm font-medium text-ink-muted dark:text-slate-400">{{ __('salles.stats.week') }}</p>
            <p class="mt-2 font-display text-2xl font-bold">{{ $taux }} %</p>
            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-white/8" role="img" aria-label="{{ $taux }} %"><div class="h-full rounded-full bg-primary-600" style="width: {{ min(100, $taux) }}%"></div></div>
            <p class="mt-1.5 text-xs text-ink-muted dark:text-slate-400">{{ trans_choice('salles.stats.half_days', $stats['semaine'], ['count' => $stats['semaine']]) }}</p>
        </div>
        <button type="button" wire:click="$set('filtre', 'a_facturer')" class="card p-5 text-left transition duration-150 hover:-translate-y-0.5 focus-visible:outline-2 focus-visible:outline-primary-600">
            <p class="text-sm font-medium text-ink-muted dark:text-slate-400">{{ __('salles.stats.to_invoice') }}</p>
            <p class="mt-2 font-display text-2xl font-bold tabular">{{ $stats['a_facturer_montant']->format() }} <span class="text-sm font-medium text-ink-muted">HT</span></p>
            <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ trans_choice('salles.stats.bookings', $stats['a_facturer'], ['count' => $stats['a_facturer']]) }}</p>
        </button>
    </div>

    {{-- Planning de la semaine --}}
    <div class="card mb-6 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-white/6">
            <div>
                <h2 class="font-semibold text-ink dark:text-white">{{ __('salles.planning') }}</h2>
                <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('salles.week_of', ['du' => \App\Support\Fmt::date($jours->first()), 'au' => \App\Support\Fmt::date($jours->last())]) }}</p>
            </div>
            <div class="flex items-center gap-1.5">
                <x-ui.button variant="ghost" size="icon" icon="chevron-left" wire:click="semaineSuivante(-1)" :aria-label="__('salles.prev_week')" />
                <x-ui.button variant="secondary" size="sm" wire:click="semaineSuivante(0)">{{ __('salles.this_week') }}</x-ui.button>
                <x-ui.button variant="ghost" size="icon" icon="chevron-right" wire:click="semaineSuivante(1)" :aria-label="__('salles.next_week')" />
            </div>
        </div>
        @if ($actives->isEmpty())
            <x-ui.empty-state :title="__('salles.empty_rooms')" :description="__('salles.empty_rooms_hint')" illustration="desk">
                @if ($peutGererSalles)<x-ui.button icon="plus" wire:click="editerSalle">{{ __('salles.new_room') }}</x-ui.button>@endif
            </x-ui.empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[880px] table-fixed border-collapse text-sm">
                    <thead>
                        <tr class="text-left text-xs text-ink-muted dark:text-slate-400">
                            <th scope="col" class="w-48 px-4 py-3 font-semibold uppercase">{{ __('salles.room') }}</th>
                            @foreach ($jours as $j)
                                <th scope="col" @class(['px-2 py-3 font-semibold', 'text-primary-700 dark:text-primary-300' => $j->isSameDay($aujourdhui)])>
                                    <span class="capitalize">{{ $j->translatedFormat('D') }}</span> {{ $j->format('d/m') }}
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($actives as $salle)
                            <tr wire:key="pl-{{ $salle->id }}" class="border-t border-slate-100 dark:border-white/6">
                                <th scope="row" class="px-4 py-3 text-left align-top font-normal">
                                    <p class="font-semibold text-ink dark:text-white">{{ $salle->nom }}</p>
                                    <p class="text-xs text-ink-muted dark:text-slate-400">{{ trans_choice('salles.seats', $salle->capacite, ['count' => $salle->capacite]) }}</p>
                                </th>
                                @foreach ($jours as $j)
                                    @php
                                        $cases = $planning[$salle->id][$j->toDateString()] ?? [];
                                        $journee = isset($cases['matin']) && $cases['matin']->creneau === \App\Enums\Creneau::Journee ? $cases['matin'] : null;
                                    @endphp
                                    <td class="px-1.5 py-2 align-top">
                                        <div class="flex h-[92px] flex-col gap-1">
                                            @if ($journee)
                                                @include('livewire.salles.partials.case', ['r' => $journee, 'plein' => true])
                                            @else
                                                @foreach (['matin', 'apres_midi'] as $demi)
                                                    @if (isset($cases[$demi]))
                                                        @include('livewire.salles.partials.case', ['r' => $cases[$demi], 'plein' => false])
                                                    @else
                                                        @php $passe = \Carbon\CarbonImmutable::parse($j->toDateString().' '.\App\Enums\Creneau::from($demi)->debut())->lessThanOrEqualTo($maintenant); @endphp
                                                        @if ($peutReserver && ! $passe)
                                                            <button type="button" wire:click="nouvelle({{ $salle->id }}, '{{ $j->toDateString() }}', '{{ $demi }}')"
                                                                class="group flex flex-1 items-center justify-center rounded-lg border border-dashed border-emerald-300 bg-emerald-50/60 text-xs font-medium text-emerald-700 transition duration-150 hover:border-emerald-500 hover:bg-emerald-50 focus-visible:outline-2 focus-visible:outline-primary-600 dark:border-emerald-400/30 dark:bg-emerald-400/5 dark:text-emerald-300"
                                                                aria-label="{{ __('salles.book_slot', ['salle' => $salle->nom, 'date' => \App\Support\Fmt::date($j), 'creneau' => mb_strtolower(\App\Enums\Creneau::from($demi)->label())]) }}">
                                                                <span class="group-hover:hidden">{{ \App\Enums\Creneau::from($demi)->label() }}</span>
                                                                <span class="hidden items-center gap-1 group-hover:inline-flex"><x-heroicon-m-plus class="size-3.5" aria-hidden="true" />{{ __('salles.book') }}</span>
                                                            </button>
                                                        @else
                                                            <div class="flex flex-1 items-center justify-center rounded-lg bg-slate-50 text-xs text-slate-400 dark:bg-white/3 dark:text-slate-500">{{ \App\Enums\Creneau::from($demi)->label() }}</div>
                                                        @endif
                                                    @endif
                                                @endforeach
                                            @endif
                                        </div>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="flex flex-wrap gap-4 border-t border-slate-100 px-5 py-3 text-xs text-ink-muted dark:border-white/6 dark:text-slate-400">
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm border border-dashed border-emerald-400 bg-emerald-50" aria-hidden="true"></span>{{ __('salles.legend.free') }}</span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-amber-200" aria-hidden="true"></span>{{ __('salles.legend.booked') }}</span>
                <span>{{ __('salles.legend.hours', ['matin' => \App\Enums\Creneau::Matin->horaires(), 'apres_midi' => \App\Enums\Creneau::ApresMidi->horaires()]) }}</span>
            </p>
        @endif
    </div>

    {{-- Réservations --}}
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('salles.filter') }}">
            @foreach (\App\Livewire\Salles\SalleIndex::FILTRES as $f)
                <x-ui.button :variant="$filtre === $f ? 'primary' : 'ghost'" size="sm" wire:click="$set('filtre', '{{ $f }}')" aria-pressed="{{ $filtre === $f ? 'true' : 'false' }}">{{ __('salles.filters.'.$f) }}</x-ui.button>
            @endforeach
        </div>
        <div class="w-full sm:w-72">
            <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('salles.search')" :aria-label="__('salles.search')" />
        </div>
    </div>

    <x-ui.table :paginator="$this->reservations">
        <x-slot:head>
            <x-ui.th>{{ __('salles.fields.date') }}</x-ui.th>
            <x-ui.th>{{ __('salles.room') }}</x-ui.th>
            <x-ui.th>{{ __('salles.fields.client') }}</x-ui.th>
            <x-ui.th class="hidden lg:table-cell">{{ __('salles.fields.objet') }}</x-ui.th>
            <x-ui.th align="right">{{ __('salles.amount') }}</x-ui.th>
            <x-ui.th>{{ __('salles.status') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>
        @forelse ($this->reservations as $r)
            @php
                // Période : une ligne pour tous ses jours ; jour isolé : la réservation seule.
                $jours = $r->estPeriode() ? $r->jours : collect([$r]);
                $actifs = $jours->reject(fn ($j) => $j->estAnnulee());
                $toutAnnule = $actifs->isEmpty();
                $vus = $toutAnnule ? $jours : $actifs;
                $montant = \App\Support\Money::ofMillimes((int) $vus->sum(fn ($j) => $j->montant_ht->millimes));
                $incluses = (int) $vus->sum('demi_journees_incluses');
                $factures = $actifs->pluck('facture')->filter()->unique('id');
                $aFacturer = $actifs->contains(fn ($j) => $j->estAFacturer());
                $facturable = $jours->first(fn ($j) => auth()->user()?->can('facturer', $j));
                $annulable = $jours->first(fn ($j) => auth()->user()?->can('annuler', $j));
                $annules = $jours->count() - $actifs->count();
            @endphp
            <tr wire:key="r-{{ $r->id }}" @class(['opacity-60' => $toutAnnule])>
                <x-ui.td class="whitespace-nowrap">
                    @if ($r->estPeriode())
                        <p class="font-medium tabular">{{ __('salles.period', ['du' => \App\Support\Fmt::date($jours->first()->date), 'au' => \App\Support\Fmt::date($jours->last()->date)]) }}</p>
                        <p class="text-xs text-ink-muted dark:text-slate-400">
                            {{ $r->creneau->label() }} · {{ trans_choice('salles.days', $vus->count(), ['count' => $vus->count()]) }}@if ($annules > 0 && ! $toutAnnule) · {{ trans_choice('salles.cancelled_days', $annules, ['count' => $annules]) }}@endif
                        </p>
                    @else
                        <p class="font-medium tabular">@date($r->date)</p>
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ $r->creneau->label() }} · {{ $r->creneau->horaires() }}</p>
                    @endif
                </x-ui.td>
                <x-ui.td>{{ $r->salle->nom }}</x-ui.td>
                <x-ui.td>
                    <a href="{{ route('clients.show', $r->client_id) }}" class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $r->client->raison_sociale }}</a>
                    <span class="mt-0.5 flex flex-wrap gap-1">
                        @if ($r->client->passager)<x-ui.badge>{{ __('salles.passenger') }}</x-ui.badge>@endif
                        @if ($r->origine === 'portail')<x-ui.badge color="info">{{ __('salles.from_portal') }}</x-ui.badge>@endif
                    </span>
                </x-ui.td>
                <x-ui.td class="hidden max-w-60 truncate text-ink-muted lg:table-cell dark:text-slate-400">
                    {{ $r->objet ?? '—' }}@if ($r->participants) · {{ trans_choice('salles.people', $r->participants, ['count' => $r->participants]) }}@endif
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular">
                    @if ($montant->isZero())
                        <x-ui.badge color="success">{{ __('salles.included') }}</x-ui.badge>
                    @else
                        {{ $montant->format() }}
                        @if ($incluses > 0)<p class="text-xs text-emerald-700 dark:text-emerald-300">{{ trans_choice('salles.half_included', $incluses, ['count' => $incluses]) }}</p>@endif
                    @endif
                </x-ui.td>
                <x-ui.td>
                    <span class="flex flex-wrap gap-1">
                        @if ($toutAnnule)
                            <x-ui.badge color="neutral">{{ __('salles.statuses.cancelled') }}</x-ui.badge>
                        @else
                            @foreach ($factures as $f)
                                <a href="{{ route('factures.show', $f->id) }}" class="hover:underline"><x-ui.badge color="primary" icon="document-text">{{ $f->numero }}</x-ui.badge></a>
                            @endforeach
                            @if ($aFacturer)
                                <x-ui.badge color="warning" dot>{{ __('salles.statuses.to_invoice') }}</x-ui.badge>
                            @elseif ($factures->isEmpty())
                                <x-ui.badge color="success" dot>{{ __('salles.statuses.confirmed') }}</x-ui.badge>
                            @endif
                        @endif
                    </span>
                </x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    @if ($facturable)
                        <x-ui.button variant="ghost" size="sm" icon="document-currency-euro" wire:click="facturer({{ $facturable->id }})" loading="facturer({{ $facturable->id }})">{{ $r->estPeriode() ? __('salles.invoice_period') : __('salles.invoice') }}</x-ui.button>
                    @endif
                    @if ($annulable)
                        <x-ui.button variant="ghost" size="icon" icon="x-circle" wire:click="confirmerAnnulation({{ $r->id }})" :aria-label="__('salles.cancel_booking')" :title="__('salles.cancel_booking')" />
                    @endif
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="7"><x-ui.empty-state :title="__('salles.empty')" :description="__('salles.empty_hint')" illustration="desk" /></td></tr>
        @endforelse
    </x-ui.table>

    @if ($peutGererSalles && $this->salles->isNotEmpty())
        <div class="mt-6 card p-5">
            <h2 class="mb-3 font-semibold text-ink dark:text-white">{{ __('salles.rooms') }}</h2>
            <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($this->salles as $s)
                    <li wire:key="s-{{ $s->id }}" class="flex items-start justify-between gap-3 rounded-xl border border-slate-100 p-4 dark:border-white/8">
                        <div class="min-w-0">
                            <p class="font-semibold">{{ $s->nom }} @unless ($s->active)<x-ui.badge>{{ __('salles.inactive') }}</x-ui.badge>@endunless</p>
                            <p class="text-xs text-ink-muted dark:text-slate-400">{{ trans_choice('salles.seats', $s->capacite, ['count' => $s->capacite]) }}@if ($s->equipements) · {{ $s->equipements }}@endif</p>
                            <p class="mt-1 text-sm tabular">{{ __('salles.prices', ['demi' => $s->tarif_demi_journee->format(), 'journee' => $s->tarif_journee->format()]) }}</p>
                        </div>
                        <x-ui.button variant="ghost" size="icon" icon="pencil-square" wire:click="editerSalle({{ $s->id }})" :aria-label="__('salles.edit_room', ['nom' => $s->nom])" />
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Tiroir : réservation --}}
    <x-ui.drawer wire:model="showDrawer" :title="__('salles.new_booking')" :description="__('salles.new_booking_hint')">
        <form id="salle-resa-form" wire:submit="reserver" class="space-y-5">
            <x-ui.field :label="__('salles.fields.salle')" for="resa-salle" error="salle_id" required>
                <x-ui.select id="resa-salle" wire:model.live="salle_id">
                    @foreach ($actives as $s)
                        <option value="{{ $s->id }}">{{ $s->nom }} — {{ trans_choice('salles.seats', $s->capacite, ['count' => $s->capacite]) }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
            <div class="inline-flex rounded-lg bg-slate-100 p-1 text-sm dark:bg-white/6" role="radiogroup" aria-label="{{ __('salles.mode') }}">
                <label @class(['cursor-pointer rounded-md px-3 py-1.5 font-medium', 'bg-white shadow-sm dark:bg-white/10' => ! $periode])>
                    <input type="radio" class="sr-only" wire:model.live="periode" value="0">{{ __('salles.mode_day') }}
                </label>
                <label @class(['cursor-pointer rounded-md px-3 py-1.5 font-medium', 'bg-white shadow-sm dark:bg-white/10' => $periode])>
                    <input type="radio" class="sr-only" wire:model.live="periode" value="1">{{ __('salles.mode_period') }}
                </label>
            </div>
            @if ($periode)
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('salles.date_from')" for="resa-date" error="date" required>
                        <x-ui.input id="resa-date" type="date" wire:model.live="date" :min="$aujourdhui->toDateString()" />
                    </x-ui.field>
                    <x-ui.field :label="__('salles.date_to')" for="resa-date-fin" required>
                        <x-ui.input id="resa-date-fin" type="date" wire:model.live="date_fin" :min="$date ?: $aujourdhui->toDateString()" />
                    </x-ui.field>
                </div>
                @error('date_fin')<p class="-mt-3 text-sm text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
                <x-ui.field :label="__('salles.fields.creneau')" for="resa-creneau" error="creneau" :hint="__('salles.period_each_day', ['creneau' => \App\Enums\Creneau::tryFrom($creneau)?->label() ?? '', 'horaires' => \App\Enums\Creneau::tryFrom($creneau)?->horaires() ?? ''])" required>
                    <x-ui.select id="resa-creneau" wire:model.live="creneau">
                        @foreach (\App\Enums\Creneau::cases() as $c)
                            <option value="{{ $c->value }}">{{ $c->label() }} ({{ $c->horaires() }})</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <label class="flex items-center gap-3 text-sm">
                    <input type="checkbox" wire:model.live="weekEnd" class="size-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                    {{ __('salles.weekend') }}
                </label>
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('salles.fields.date')" for="resa-date" error="date" required>
                        <x-ui.input id="resa-date" type="date" wire:model.live="date" :min="$aujourdhui->toDateString()" />
                    </x-ui.field>
                    <x-ui.field :label="__('salles.fields.creneau')" for="resa-creneau" error="creneau" required>
                        <x-ui.select id="resa-creneau" wire:model.live="creneau">
                            @foreach (\App\Enums\Creneau::cases() as $c)
                                <option value="{{ $c->value }}">{{ $c->label() }} ({{ $c->horaires() }})</option>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>
                </div>
            @endif

            <fieldset class="space-y-3">
                <legend class="mb-2 text-sm font-semibold">{{ __('salles.fields.client') }}</legend>
                <div class="inline-flex rounded-lg bg-slate-100 p-1 text-sm dark:bg-white/6" role="radiogroup">
                    <label @class(['cursor-pointer rounded-md px-3 py-1.5 font-medium', 'bg-white shadow-sm dark:bg-white/10' => ! $passager])>
                        <input type="radio" class="sr-only" wire:model.live="passager" value="0">{{ __('salles.existing_client') }}
                    </label>
                    <label @class(['cursor-pointer rounded-md px-3 py-1.5 font-medium', 'bg-white shadow-sm dark:bg-white/10' => $passager])>
                        <input type="radio" class="sr-only" wire:model.live="passager" value="1">{{ __('salles.new_passenger') }}
                    </label>
                </div>
                @if ($passager)
                    <x-ui.field :label="__('salles.fields.raison_sociale')" for="p-rs" error="nouveau.raison_sociale" required>
                        <x-ui.input id="p-rs" wire:model="nouveau.raison_sociale" maxlength="150" />
                    </x-ui.field>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.field :label="__('salles.fields.telephone')" for="p-tel" error="nouveau.telephone" required>
                            <x-ui.input id="p-tel" type="tel" wire:model="nouveau.telephone" maxlength="30" />
                        </x-ui.field>
                        <x-ui.field :label="__('salles.fields.email')" for="p-mail" error="nouveau.email">
                            <x-ui.input id="p-mail" type="email" wire:model="nouveau.email" maxlength="150" />
                        </x-ui.field>
                    </div>
                    <x-ui.field :label="__('salles.fields.identifiant_fiscal')" for="p-mf" error="nouveau.identifiant_fiscal" :hint="__('salles.passenger_hint')">
                        <x-ui.input id="p-mf" wire:model="nouveau.identifiant_fiscal" maxlength="30" />
                    </x-ui.field>
                @else
                    <x-ui.field :label="__('salles.fields.client')" for="resa-client" error="client_id" required class="[&>label]:sr-only">
                        <x-ui.select id="resa-client" wire:model.live="client_id">
                            <option value="">{{ __('bureaux.choose_client') }}</option>
                            @foreach ($this->clients as $c)
                                <option value="{{ $c->id }}">{{ $c->raison_sociale }}{{ $c->passager ? ' ('.__('salles.passenger').')' : '' }}</option>
                            @endforeach
                        </x-ui.select>
                    </x-ui.field>
                @endif
            </fieldset>

            <div class="grid gap-4 sm:grid-cols-[1fr_8rem]">
                <x-ui.field :label="__('salles.fields.objet')" for="resa-objet" error="objet">
                    <x-ui.input id="resa-objet" wire:model="objet" maxlength="160" :placeholder="__('salles.objet_placeholder')" />
                </x-ui.field>
                <x-ui.field :label="__('salles.fields.participants')" for="resa-pers" error="participants">
                    <x-ui.input id="resa-pers" type="number" min="1" wire:model="participants" />
                </x-ui.field>
            </div>

            @if ($apercu)
                <div class="rounded-xl bg-slate-50 p-4 text-sm dark:bg-white/4" aria-live="polite">
                    @if ($periode)
                        <p class="mb-2 font-medium">{{ __('salles.period_summary', ['jours' => trans_choice('salles.days', $apercu['jours'], ['count' => $apercu['jours']]), 'creneau' => mb_strtolower(\App\Enums\Creneau::from($creneau)->label())]) }}</p>
                        @if ($apercu['conflits'] !== [])
                            <p class="mb-2 text-xs text-red-700 dark:text-red-300">{{ (new \App\Exceptions\PeriodeIndisponible($apercu['conflits']))->getMessage() }}</p>
                        @else
                            <p class="mb-2 text-xs text-emerald-700 dark:text-emerald-300">{{ __('salles.period_free') }}</p>
                        @endif
                    @endif
                    <div class="flex justify-between"><span>{{ __('salles.price') }}</span><span class="tabular">{{ $apercu['prix']->format() }} HT</span></div>
                    @if ($apercu['forfait']['incluses'] > 0)
                        <p class="mt-1 text-xs text-emerald-700 dark:text-emerald-300">
                            {{ __('salles.package', ['restantes' => $apercu['forfait']['restantes'], 'incluses' => $apercu['forfait']['incluses']]) }}@if ($apercu['incluses'] > 0) — {{ trans_choice('salles.half_included', $apercu['incluses'], ['count' => $apercu['incluses']]) }}@endif
                        </p>
                    @endif
                    <div class="mt-2 flex justify-between border-t border-slate-200 pt-2 font-semibold dark:border-white/10">
                        <span>{{ __('salles.to_pay') }}</span>
                        <span class="tabular">{{ $apercu['montant']->isZero() ? __('salles.included') : $apercu['montant']->format().' HT' }}</span>
                    </div>
                </div>
                @if ($peutFacturer && ! $apercu['montant']->isZero())
                    <x-ui.checkbox id="resa-facturer" wire:model="facturerMaintenant" :label="__('factures.avance.now')" :description="__('salles.invoice_now_hint')" />
                @endif
            @endif
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="salle-resa-form" icon="check" loading="reserver">{{ __('salles.book') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>

    {{-- Tiroir : salle --}}
    <x-ui.drawer wire:model="showSalles" :title="$editSalleId ? __('salles.edit_room', ['nom' => $salleForm['nom']]) : __('salles.new_room')" :description="__('salles.room_hint')">
        <form id="salle-form" wire:submit="enregistrerSalle" class="space-y-5">
            <div class="grid gap-4 sm:grid-cols-[1fr_8rem]">
                <x-ui.field :label="__('salles.fields.nom')" for="s-nom" error="salleForm.nom" required>
                    <x-ui.input id="s-nom" wire:model="salleForm.nom" maxlength="80" />
                </x-ui.field>
                <x-ui.field :label="__('salles.fields.capacite')" for="s-cap" error="salleForm.capacite" required>
                    <x-ui.input id="s-cap" type="number" min="1" wire:model="salleForm.capacite" />
                </x-ui.field>
            </div>
            <x-ui.field :label="__('salles.fields.equipements')" for="s-eq" error="salleForm.equipements">
                <x-ui.input id="s-eq" wire:model="salleForm.equipements" maxlength="255" :placeholder="__('salles.equipements_placeholder')" />
            </x-ui.field>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field :label="__('salles.fields.tarif_demi_journee')" for="s-td" error="salleForm.tarif_demi_journee" required>
                    <x-ui.input id="s-td" inputmode="decimal" wire:model="salleForm.tarif_demi_journee" placeholder="70,000" />
                </x-ui.field>
                <x-ui.field :label="__('salles.fields.tarif_journee')" for="s-tj" error="salleForm.tarif_journee" required>
                    <x-ui.input id="s-tj" inputmode="decimal" wire:model="salleForm.tarif_journee" placeholder="120,000" />
                </x-ui.field>
            </div>
            <label class="flex items-center gap-3 text-sm">
                <input type="checkbox" wire:model="salleForm.active" class="size-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                {{ __('salles.active_hint') }}
            </label>
        </form>
        <x-slot:footer>
            @if ($editSalleId)
                <x-ui.button variant="ghost" icon="trash" class="mr-auto text-red-700" wire:click="supprimerSalle({{ $editSalleId }})" wire:confirm="{{ __('salles.delete_room_confirm') }}">{{ __('ui.delete') }}</x-ui.button>
            @endif
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="salle-form" icon="check" loading="enregistrerSalle">{{ __('ui.save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>

    {{-- Annulation --}}
    <x-ui.modal wire:model="showAnnuler" :title="__('salles.cancel_title')" icon="x-circle">
        @if ($r = $this->aAnnuler)
            @if ($r->estPeriode())
                @php $restants = $r->jours->filter(fn ($j) => auth()->user()?->can('annuler', $j)); @endphp
                <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('salles.cancel_period_text', ['salle' => $r->salle->nom, 'client' => $r->client->raison_sociale, 'du' => \App\Support\Fmt::date($r->jours->first()->date), 'au' => \App\Support\Fmt::date($r->jours->last()->date), 'creneau' => mb_strtolower($r->creneau->label()), 'jours' => trans_choice('salles.days', $r->jours->count(), ['count' => $r->jours->count()])]) }}</p>
                <x-ui.field :label="__('salles.cancel_which')" for="annuler-quoi" class="mt-4">
                    <x-ui.select id="annuler-quoi" wire:model="annulerQuoi">
                        <option value="periode">{{ __('salles.cancel_all_days') }} — {{ trans_choice('salles.days', $restants->count(), ['count' => $restants->count()]) }}</option>
                        @foreach ($restants as $j)
                            <option value="{{ $j->id }}">{{ __('salles.cancel_one_day', ['date' => \App\Support\Fmt::date($j->date)]) }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
            @else
                <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('salles.cancel_text', ['salle' => $r->salle->nom, 'client' => $r->client->raison_sociale, 'date' => \App\Support\Fmt::date($r->date), 'creneau' => mb_strtolower($r->creneau->label())]) }}</p>
            @endif
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.back') }}</x-ui.button>
            <x-ui.button variant="danger" icon="x-circle" wire:click="annuler" loading="annuler">{{ __('salles.cancel_booking') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
