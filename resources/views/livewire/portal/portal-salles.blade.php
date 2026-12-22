@php $delai = (int) config('citywork.salles.delai_annulation_heures'); @endphp
<div>
    <x-ui.page-header :title="__('salles.portal.title')" :description="__('salles.portal.intro', ['heures' => $delai])" icon="presentation-chart-bar" />

    <div class="grid gap-6 lg:grid-cols-[1fr_340px]">
        <section class="min-w-0 space-y-4" aria-labelledby="ps-choisir">
            <div class="card flex flex-wrap items-end justify-between gap-4 p-5">
                <div>
                    <h2 id="ps-choisir" class="font-semibold text-ink dark:text-white">{{ __('salles.portal.choose') }}</h2>
                    <p class="mt-1 text-sm text-ink-muted dark:text-slate-400">
                        {{ trans_choice('salles.portal.package', $forfait['incluses'], ['incluses' => $forfait['incluses'], 'restantes' => $forfait['restantes'], 'mois' => $jour->translatedFormat('F')]) }}
                    </p>
                </div>
                <x-ui.field :label="__('salles.fields.date')" for="ps-date" class="w-full sm:w-48">
                    <x-ui.input id="ps-date" type="date" wire:model.live="date" :min="$min" :max="$max" />
                </x-ui.field>
            </div>

            @forelse ($offres as $o)
                <div wire:key="ps-{{ $o['salle']->id }}" class="card p-5">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="font-semibold text-ink dark:text-white">{{ $o['salle']->nom }}</h3>
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ trans_choice('salles.seats', $o['salle']->capacite, ['count' => $o['salle']->capacite]) }}@if ($o['salle']->equipements) · {{ $o['salle']->equipements }}@endif</p>
                    </div>
                    @if ($o['creneaux'] === [])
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
                        <p class="text-sm">{{ $choix['salle']->nom }}<br><span class="text-ink-muted dark:text-slate-400">@date($jour) · {{ $c['creneau']->label() }} ({{ $c['creneau']->horaires() }})</span></p>
                        <x-ui.field :label="__('salles.fields.objet')" for="ps-objet" :error="$errors->first('objet')">
                            <x-ui.input id="ps-objet" wire:model="objet" maxlength="160" />
                        </x-ui.field>
                        <x-ui.field :label="__('salles.fields.participants')" for="ps-pers" :error="$errors->first('participants')">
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
                @forelse ($mesReservations as $r)
                    <div wire:key="pm-{{ $r->id }}" class="flex items-start justify-between gap-3 border-t border-slate-100 py-3 first:border-0 first:pt-0 dark:border-white/6">
                        <div class="text-sm">
                            <p class="font-semibold">@date($r->date) · {{ $r->creneau->label() }}</p>
                            <p class="text-ink-muted dark:text-slate-400">{{ $r->salle->nom }} · {{ $r->montant_ht->isZero() ? __('salles.included') : $r->montant_ht->format().' HT' }}</p>
                            <p class="text-xs text-ink-muted dark:text-slate-400">
                                {{ $r->annulableParLeClient() ? __('salles.portal.cancel_until', ['date' => \App\Support\Fmt::date($r->debut()->subHours($delai)), 'heure' => $r->debut()->subHours($delai)->format('G').' h'.($r->debut()->subHours($delai)->format('i') !== '00' ? ' '.$r->debut()->subHours($delai)->format('i') : '')]) : __('salles.portal.not_cancellable') }}
                            </p>
                        </div>
                        @can('annuler', $r)
                            <x-ui.button variant="ghost" size="sm" icon="x-circle" wire:click="annuler({{ $r->id }})" wire:confirm="{{ __('salles.cancel_title') }}">{{ __('ui.cancel') }}</x-ui.button>
                        @endcan
                    </div>
                @empty
                    <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('salles.portal.none') }}</p>
                @endforelse
            </div>
        </aside>
    </div>
</div>
