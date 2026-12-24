@php $delai = \App\Models\Centre::current()->reglesAnnulation()['salle_heures']; @endphp
<div>
    <x-ui.page-header :title="__('salles.portal.title')" :description="__('salles.portal.intro', ['heures' => $delai])" icon="presentation-chart-bar" />

    <div class="grid gap-6 lg:grid-cols-[1fr_340px]">
        <section class="min-w-0 space-y-4" aria-labelledby="ps-choisir">
            <div class="card space-y-4 p-5">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 id="ps-choisir" class="font-semibold text-ink dark:text-white">{{ $periode ? __('salles.portal.choose_period') : __('salles.portal.choose') }}</h2>
                        <p class="mt-1 text-sm text-ink-muted dark:text-slate-400">
                            {{ trans_choice('salles.portal.package', $forfait['incluses'], ['incluses' => $forfait['incluses'], 'restantes' => $forfait['restantes'], 'mois' => $jour->translatedFormat('F')]) }}
                        </p>
                    </div>
                    <div class="inline-flex rounded-lg bg-slate-100 p-1 text-sm dark:bg-white/6" role="radiogroup" aria-label="{{ __('salles.mode') }}">
                        <label @class(['cursor-pointer rounded-md px-3 py-1.5 font-medium', 'bg-white shadow-sm dark:bg-white/10' => ! $periode])>
                            <input type="radio" class="sr-only" wire:model.live="periode" value="0">{{ __('salles.mode_day') }}
                        </label>
                        <label @class(['cursor-pointer rounded-md px-3 py-1.5 font-medium', 'bg-white shadow-sm dark:bg-white/10' => $periode])>
                            <input type="radio" class="sr-only" wire:model.live="periode" value="1">{{ __('salles.mode_period') }}
                        </label>
                    </div>
                </div>
                @if ($periode)
                    <div class="grid gap-4 sm:grid-cols-3">
                        <x-ui.field :label="__('salles.date_from')" for="ps-date">
                            <x-ui.input id="ps-date" type="date" wire:model.live="date" :min="$min" :max="$max" />
                        </x-ui.field>
                        <x-ui.field :label="__('salles.date_to')" for="ps-date-fin">
                            <x-ui.input id="ps-date-fin" type="date" wire:model.live="dateFin" :min="$jour->toDateString()" :max="$max" />
                        </x-ui.field>
                        <x-ui.field :label="__('salles.fields.creneau')" for="ps-creneau">
                            <x-ui.select id="ps-creneau" wire:model.live="creneauPeriode">
                                @foreach (\App\Enums\Creneau::cases() as $c)
                                    <option value="{{ $c->value }}">{{ $c->label() }} ({{ $c->horaires() }})</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <label class="flex items-center gap-3">
                            <input type="checkbox" wire:model.live="weekEnd" class="size-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500">
                            {{ __('salles.weekend') }}
                        </label>
                        <p class="text-ink-muted dark:text-slate-400">{{ __('salles.period', ['du' => \App\Support\Fmt::date($jour), 'au' => \App\Support\Fmt::date($fin)]) }} · {{ trans_choice('salles.days', $nbJours, ['count' => $nbJours]) }}</p>
                    </div>
                    @if ($nbJours === 0)
                        <p class="text-sm text-amber-800 dark:text-amber-200" role="status">{{ __('salles.errors.period_empty') }}</p>
                    @endif
                @else
                    <x-ui.field :label="__('salles.fields.date')" for="ps-date" class="w-full sm:w-48">
                        <x-ui.input id="ps-date" type="date" wire:model.live="date" :min="$min" :max="$max" />
                    </x-ui.field>
                @endif
            </div>

            @forelse ($offres as $o)
                <div wire:key="ps-{{ $o['salle']->id }}" class="card p-5">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="font-semibold text-ink dark:text-white">{{ $o['salle']->nom }}</h3>
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ trans_choice('salles.seats', $o['salle']->capacite, ['count' => $o['salle']->capacite]) }}@if ($o['salle']->equipements) · {{ $o['salle']->equipements }}@endif</p>
                    </div>
                    @if ($periode)
                        @if ($o['creneaux'] !== [])
                            @php $c = $o['creneaux'][0]; $actif = $salleChoisie === $o['salle']->id; @endphp
                            @if ($o['libre'])
                                <button type="button" wire:click="choisirPeriode({{ $o['salle']->id }})" aria-pressed="{{ $actif ? 'true' : 'false' }}"
                                    @class(['mt-3 flex w-full items-center justify-between gap-3 rounded-xl border p-3 text-left transition duration-150 focus-visible:outline-2 focus-visible:outline-primary-600',
                                        'border-primary-500 bg-primary-50 ring-1 ring-primary-500 dark:bg-primary-400/10' => $actif,
                                        'border-emerald-200 bg-emerald-50/50 hover:border-emerald-400 dark:border-emerald-400/20 dark:bg-emerald-400/5' => ! $actif])>
                                    <span>
                                        <span class="block text-sm font-semibold">{{ __('salles.period_summary', ['jours' => trans_choice('salles.days', $nbJours, ['count' => $nbJours]), 'creneau' => mb_strtolower($c['creneau']->label())]) }}</span>
                                        <span class="block text-xs text-ink-muted dark:text-slate-400">{{ $c['creneau']->horaires() }}</span>
                                    </span>
                                    <span class="text-sm font-semibold tabular">{{ $c['montant']->isZero() ? __('salles.included') : $c['montant']->format().' HT' }}</span>
                                </button>
                            @else
                                <p class="mt-3 text-sm text-ink-muted dark:text-slate-400">{{ __('salles.portal.period_full') }}</p>
                            @endif
                        @endif
                    @elseif ($o['creneaux'] === [])
                        <p class="mt-3 text-sm text-ink-muted dark:text-slate-400">{{ __('salles.portal.full') }}</p>
                    @else
                        <div class="mt-3 grid gap-2 sm:grid-cols-3" role="group" aria-label="{{ __('salles.portal.available') }} — {{ $o['salle']->nom }}">
                            @foreach ($o['creneaux'] as $c)
                                @php $actif = $salleChoisie === $o['salle']->id && $creneauChoisi === $c['creneau']->value; @endphp
                                <button type="button" wire:click="choisir({{ $o['salle']->id }}, '{{ $c['creneau']->value }}')" aria-pressed="{{ $actif ? 'true' : 'false' }}"
                                    @class(['rounded-xl border p-3 text-left transition duration-150 focus-visible:outline-2 focus-visible:outline-primary-600',
                                        'border-primary-500 bg-primary-50 ring-1 ring-primary-500 dark:bg-primary-400/10' => $actif,
                                        'border-emerald-200 bg-emerald-50/50 hover:border-emerald-400 dark:border-emerald-400/20 dark:bg-emerald-400/5' => ! $actif])>
                                    <p class="text-sm font-semibold">{{ $c['creneau']->label() }}</p>
                                    <p class="text-xs text-ink-muted dark:text-slate-400">{{ $c['creneau']->horaires() }}</p>
                                    <p class="mt-1 text-sm tabular">{{ $c['montant']->isZero() ? __('salles.included') : $c['montant']->format().' HT' }}</p>
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
            @empty
                <div class="card"><x-ui.empty-state :title="__('salles.empty_rooms')" illustration="desk" /></div>
            @endforelse
        </section>

        <aside class="space-y-4">
            @if ($choix)
                @php $c = collect($choix['creneaux'])->first(fn ($x) => $x['creneau']->value === $creneauChoisi); @endphp
                @if ($c)
                    <form wire:submit="reserver" class="card space-y-4 p-5" aria-labelledby="ps-confirm">
                        <h2 id="ps-confirm" class="font-semibold text-ink dark:text-white">{{ __('salles.portal.confirm') }}</h2>
                        <p class="text-sm">{{ $choix['salle']->nom }}<br><span class="text-ink-muted dark:text-slate-400">
                            @if ($periode)
                                {{ __('salles.period', ['du' => \App\Support\Fmt::date($jour), 'au' => \App\Support\Fmt::date($fin)]) }} · {{ trans_choice('salles.days', $nbJours, ['count' => $nbJours]) }}<br>{{ __('salles.period_each_day', ['creneau' => $c['creneau']->label(), 'horaires' => $c['creneau']->horaires()]) }}
                            @else
                                @date($jour) · {{ $c['creneau']->label() }} ({{ $c['creneau']->horaires() }})
                            @endif
                        </span></p>
                        <x-ui.field :label="__('salles.fields.objet')" for="ps-objet" error="objet">
                            <x-ui.input id="ps-objet" wire:model="objet" maxlength="160" />
                        </x-ui.field>
                        <x-ui.field :label="__('salles.fields.participants')" for="ps-pers" error="participants">
                            <x-ui.input id="ps-pers" type="number" min="1" :max="$choix['salle']->capacite" wire:model="participants" />
                        </x-ui.field>
                        <div class="rounded-lg bg-slate-50 p-3 text-sm dark:bg-white/4">
                            <div class="flex justify-between font-semibold"><span>{{ __('salles.to_pay') }}</span><span class="tabular">{{ $c['montant']->isZero() ? __('salles.included') : $c['montant']->format().' HT' }}</span></div>
                            @if ($c['incluses'] > 0 && ! $c['montant']->isZero())<p class="text-xs text-emerald-700 dark:text-emerald-300">{{ trans_choice('salles.half_included', $c['incluses'], ['count' => $c['incluses']]) }}</p>@endif
                        </div>
                        @error('creneauChoisi')<p class="text-sm text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
                        <x-ui.button type="submit" icon="check" class="w-full" loading="reserver">{{ __('salles.book') }}</x-ui.button>
                    </form>
                @endif
            @endif

            <div class="card p-5">
                <h2 class="mb-3 font-semibold text-ink dark:text-white">{{ __('salles.portal.mine') }}</h2>
                @forelse ($mesReservations as $groupe)
                    @php
                        $r = $groupe->first();
                        $montant = \App\Support\Money::ofMillimes((int) $groupe->sum(fn ($j) => $j->montant_ht->millimes));
                        $annulable = $groupe->contains(fn ($j) => auth()->user()?->can('annuler', $j));
                    @endphp
                    <div wire:key="pm-{{ $r->id }}" class="flex items-start justify-between gap-3 border-t border-slate-100 py-3 first:border-0 first:pt-0 dark:border-white/6">
                        <div class="text-sm">
                            @if ($groupe->count() > 1)
                                <p class="font-semibold">{{ __('salles.period', ['du' => \App\Support\Fmt::date($r->date), 'au' => \App\Support\Fmt::date($groupe->last()->date)]) }}</p>
                                <p class="text-ink-muted dark:text-slate-400">{{ $r->creneau->label() }} · {{ trans_choice('salles.days', $groupe->count(), ['count' => $groupe->count()]) }}</p>
                            @else
                                <p class="font-semibold">@date($r->date) · {{ $r->creneau->label() }}</p>
                            @endif
                            <p class="text-ink-muted dark:text-slate-400">{{ $r->salle->nom }} · {{ $montant->isZero() ? __('salles.included') : $montant->format().' HT' }}</p>
                            <p class="text-xs text-ink-muted dark:text-slate-400">
                                @if ($annulable)
                                    @php $limite = $r->debut()->subHours($delai); @endphp
                                    {{ now()->lessThanOrEqualTo($limite) ? __('salles.portal.cancel_until', ['date' => \App\Support\Fmt::date($limite), 'heure' => $limite->format('G').' h'.($limite->format('i') !== '00' ? ' '.$limite->format('i') : '')]) : __('salles.portal.cancel_with_fees') }}
                                @else
                                    {{ __('salles.portal.not_cancellable') }}
                                @endif
                            </p>
                        </div>
                        @if ($annulable)
                            <x-ui.button variant="ghost" size="sm" icon="x-circle" wire:click="demanderAnnulation({{ $r->id }})">{{ __('ui.cancel') }}</x-ui.button>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('salles.portal.none') }}</p>
                @endforelse
            </div>
        </aside>
    </div>

    <x-ui.modal wire:model="showAnnuler" :title="__('annulations.portal_confirm_title')" icon="x-circle" tone="danger">
        @if ($devis = $this->devisAnnulation())
            <p class="text-sm font-semibold text-ink dark:text-white">{{ $devis->libelle }}</p>
            @include('livewire.partials.annulation-frais', ['devis' => $devis, 'type' => 'salle', 'modifiable' => false, 'avertissement' => null])
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.back') }}</x-ui.button>
            @if ($annulerId && ($this->devisAnnulation()?->possible() ?? false))
                <x-ui.button variant="danger" icon="x-circle" wire:click="annuler({{ $annulerId }})" loading="annuler">{{ __('annulations.confirm') }}</x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.modal>
</div>
