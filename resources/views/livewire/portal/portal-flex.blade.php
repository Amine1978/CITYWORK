@php use App\Support\Fmt; @endphp
<div>
    <x-ui.page-header :title="__('flex.portal.title')" :description="__('flex.portal.description')" icon="ticket" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <x-ui.card :title="__('flex.portal.carnets')" :padding="false">
                @if ($carnets->isEmpty())
                    <x-ui.empty-state :title="__('flex.portal.empty')" :description="__('flex.portal.empty_text')" illustration="desk" />
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/5">
                        @foreach ($carnets as $c)
                            @php $pct = $c->journees > 0 ? (int) round(100 * $c->journeesRestantes() / $c->journees) : 0; @endphp
                            <li class="px-5 py-4" wire:key="pcarnet-{{ $c->id }}">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="font-semibold">{{ $c->nom }}</p>
                                    <x-ui.badge :color="$c->couleur()" dot>{{ __('flex.statuts.'.$c->statut()) }}</x-ui.badge>
                                </div>
                                <div class="mt-2 flex items-center justify-between text-sm tabular">
                                    <span>{{ trans_choice('flex.days_left', $c->journeesRestantes(), ['count' => $c->journeesRestantes()]) }} / {{ $c->journees }}</span>
                                    @if ($c->demi_journees_salle > 0)
                                        <span class="text-ink-muted dark:text-slate-400">{{ trans_choice('flex.portal.salle_left', $c->salleRestantes(), ['count' => $c->salleRestantes()]) }}</span>
                                    @endif
                                </div>
                                <div class="mt-1.5 h-2 rounded-full bg-slate-100 dark:bg-white/10" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $c->nom }}">
                                    <div class="h-2 rounded-full bg-primary-500" style="width: {{ $pct }}%"></div>
                                </div>
                                <p class="mt-1.5 text-xs text-ink-muted dark:text-slate-400">
                                    @if ($c->active_le)
                                        {{ __('flex.portal.valid', ['du' => Fmt::date($c->active_le), 'au' => Fmt::date($c->expire_le)]) }}
                                    @else
                                        {{ __('flex.portal.pending', ['numero' => $c->facture?->numero]) }}
                                    @endif
                                </p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>

            <x-ui.card :title="__('flex.portal.history')" :padding="false">
                @if ($historique->isEmpty())
                    <p class="px-5 py-4 text-sm text-ink-muted dark:text-slate-400">{{ __('flex.history_empty') }}</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/5">
                        @foreach ($historique as $p)
                            <li @class(['flex items-center gap-3 px-5 py-2.5 text-sm', 'opacity-50 line-through' => $p->estAnnule()]) wire:key="ph-{{ $p->id }}">
                                <span class="w-24 tabular">{{ Fmt::date($p->date) }}</span>
                                <span>
                                    @if ($p->type === 'salle')
                                        {{ trans_choice('flex.salle_passage', $p->quantite, ['count' => $p->quantite, 'salle' => $p->reservation?->salle->nom ?? '']) }}
                                    @else
                                        {{ __('flex.day_passage') }}
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>

        <div class="space-y-6">
            <x-ui.card :title="__('flex.portal.book_title')" :description="trans_choice('flex.days_left', $solde['journees'], ['count' => $solde['journees']])">
                @if ($solde['journees'] > 0)
                    <form wire:submit="reserver" class="space-y-4">
                        <x-ui.field :label="__('flex.portal.date')" for="date" required error="date">
                            <x-ui.input id="date" type="date" wire:model="date" min="{{ now()->toDateString() }}" :max="$max" />
                        </x-ui.field>
                        <x-ui.button type="submit" class="w-full" icon="calendar-days" loading="reserver">{{ __('flex.portal.book') }}</x-ui.button>
                    </form>
                    @if ($solde['salle'] > 0)
                        <p class="mt-3 text-xs text-ink-muted dark:text-slate-400">{{ trans_choice('flex.portal.salle_hint', $solde['salle'], ['count' => $solde['salle']]) }} <a href="{{ route('portal.salles') }}" wire:navigate class="font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ __('portal.nav.salles') }}</a></p>
                    @endif
                @else
                    <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('flex.portal.no_credit') }}</p>
                @endif
            </x-ui.card>

            <x-ui.card :title="__('flex.portal.upcoming')" :padding="false">
                @if ($aVenir->isEmpty())
                    <p class="px-5 py-4 text-sm text-ink-muted dark:text-slate-400">{{ __('flex.portal.upcoming_empty') }}</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/5">
                        @foreach ($aVenir as $p)
                            <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" wire:key="pv-{{ $p->id }}">
                                <span class="font-semibold tabular">{{ ucfirst($p->date->translatedFormat('l d/m/Y')) }}</span>
                                @if ($p->arrive_a)
                                    <x-ui.badge color="success" dot>{{ __('flex.arrived_at', ['heure' => $p->arrive_a->format('H:i')]) }}</x-ui.badge>
                                @elseif ($p->annulableParLeClient())
                                    <x-ui.button size="sm" variant="ghost" icon="x-mark" wire:click="annuler({{ $p->id }})" wire:confirm="{{ __('flex.portal.cancel_confirm') }}">{{ __('ui.cancel') }}</x-ui.button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>
    </div>
</div>
