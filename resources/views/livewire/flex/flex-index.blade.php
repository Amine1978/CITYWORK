@php use App\Support\Fmt; use App\Models\Carnet; @endphp
<div>
    <x-ui.page-header :title="__('flex.title')" :description="__('flex.description')" icon="ticket">
        <x-slot:actions>
            @if ($onglet === 'modeles' && $canGerer)
                <x-ui.button icon="plus" wire:click="nouveauType">{{ __('flex.new_type') }}</x-ui.button>
            @elseif ($canVendre)
                <x-ui.button icon="plus" wire:click="nouvelleVente">{{ __('flex.sell') }}</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="{{ __('flex.stats_label') }}">
        <x-ui.stat :label="__('flex.stats.present')" :value="$stats['presents']" icon="user-group" tone="success" :hint="Fmt::date($date)" />
        <x-ui.stat :label="__('flex.stats.booked')" :value="$stats['reserves']" icon="calendar-days" tone="amber" :hint="__('flex.stats.booked_hint')" />
        <x-ui.stat :label="__('flex.stats.free')" :value="$stats['libres'] ?? '∞'" icon="squares-plus" :hint="$stats['libres'] === null ? __('flex.stats.unlimited') : __('flex.stats.free_hint', ['places' => config('citywork.flex.places')])" />
        <x-ui.stat :label="__('flex.stats.active')" :value="$stats['actifs']" icon="ticket" tone="night" :hint="__('flex.stats.active_hint')" />
    </section>

    <div class="mb-4 flex gap-1 overflow-x-auto rounded-xl bg-slate-100 p-1 sm:inline-flex dark:bg-white/5" role="tablist" aria-label="{{ __('flex.title') }}">
        @foreach (['jour' => 'calendar', 'carnets' => 'ticket', 'modeles' => 'squares-2x2'] as $key => $icon)
            <button type="button" role="tab" aria-selected="{{ $onglet === $key ? 'true' : 'false' }}" wire:click="$set('onglet', '{{ $key }}')"
                @class([
                    'inline-flex flex-1 items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold whitespace-nowrap transition duration-150 sm:flex-none',
                    'bg-white text-ink shadow-sm dark:bg-white/10 dark:text-white' => $onglet === $key,
                    'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $onglet !== $key,
                ])>
                <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-4.5" aria-hidden="true" />{{ __('flex.tabs.'.$key) }}
            </button>
        @endforeach
    </div>

    @if ($onglet === 'jour')
        <div class="grid gap-6 xl:grid-cols-3">
            @if ($canPointer)
                <x-ui.card :title="__('flex.checkin_title')" :description="__('flex.checkin_text')" class="xl:order-2">
                    <form wire:submit="pointer" class="space-y-4">
                        <x-ui.field :label="__('flex.fields.pointageDate')" for="pointageDate" required>
                            <x-ui.input id="pointageDate" type="date" wire:model.live="pointageDate" min="{{ now()->toDateString() }}" />
                        </x-ui.field>
                        <x-ui.field :label="__('flex.fields.pointageClient')" for="pointageClient" required error="pointageClient">
                            <x-ui.select id="pointageClient" wire:model="pointageClient">
                                <option value="">{{ __('flex.choose_client') }}</option>
                                @foreach ($this->clientsAvecCarnet as $c)
                                    <option value="{{ $c['id'] }}" @disabled($c['journees'] === 0)>{{ $c['nom'] }} — {{ trans_choice('flex.days_left', $c['journees'], ['count' => $c['journees']]) }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>
                        @if ($this->clientsAvecCarnet === [])
                            <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('flex.no_client') }}</p>
                        @endif
                        <x-ui.button type="submit" class="w-full" :icon="$pointageDate === now()->toDateString() ? 'check-circle' : 'calendar-days'" loading="pointer">
                            {{ $pointageDate === now()->toDateString() ? __('flex.check_in') : __('flex.book') }}
                        </x-ui.button>
                    </form>
                </x-ui.card>
            @endif

            <x-ui.card :padding="false" class="{{ $canPointer ? 'xl:col-span-2' : 'xl:col-span-3' }}">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-white/5">
                    <div>
                        <h2 class="font-display text-base font-semibold">{{ __('flex.day_title', ['date' => Fmt::date($date)]) }}</h2>
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('flex.day_text') }}</p>
                    </div>
                    <div class="w-44">
                        <x-ui.input type="date" wire:model.live="jour" :aria-label="__('flex.situation')" value="{{ $date->toDateString() }}" />
                    </div>
                </div>
                <ul class="divide-y divide-slate-100 dark:divide-white/5">
                    @forelse ($this->passages as $p)
                        <li class="flex flex-wrap items-center gap-3 px-5 py-3" wire:key="passage-{{ $p->id }}">
                            <span @class(['grid size-9 shrink-0 place-items-center rounded-full', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300' => $p->arrive_a, 'bg-amber-50 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300' => ! $p->arrive_a])>
                                <x-dynamic-component :component="$p->arrive_a ? 'heroicon-o-check' : 'heroicon-o-clock'" class="size-4.5" aria-hidden="true" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('clients.show', $p->client_id) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $p->client->raison_sociale }}</a>
                                <p class="text-xs text-ink-muted dark:text-slate-400">{{ $p->carnet->nom }} · {{ __('flex.origins.'.$p->origine) }}</p>
                            </div>
                            @if ($p->arrive_a)
                                <x-ui.badge color="success" dot>{{ __('flex.arrived_at', ['heure' => $p->arrive_a->format('H:i')]) }}</x-ui.badge>
                            @else
                                <x-ui.badge color="warning" dot>{{ __('flex.booked_one') }}</x-ui.badge>
                            @endif
                            @if ($canPointer)
                                <div class="flex gap-1">
                                    @if (! $p->arrive_a && $p->date->isToday())
                                        <x-ui.button size="sm" variant="secondary" icon="check-circle" wire:click="marquerArrivee({{ $p->id }})">{{ __('flex.check_in') }}</x-ui.button>
                                    @endif
                                    <x-ui.button size="icon" variant="ghost" icon="x-mark" :aria-label="__('flex.cancel_passage').' — '.$p->client->raison_sociale" :title="__('flex.cancel_passage')"
                                        wire:click="annulerPassage({{ $p->id }})" wire:confirm="{{ __('flex.cancel_passage_confirm') }}" />
                                </div>
                            @endif
                        </li>
                    @empty
                        <li class="px-5 py-2">
                            <x-ui.empty-state :title="__('flex.day_empty')" :description="__('flex.day_empty_text')" illustration="desk" />
                        </li>
                    @endforelse
                </ul>
            </x-ui.card>
        </div>
    @elseif ($onglet === 'carnets')
        <x-ui.table :paginator="$this->carnets">
            <x-slot:toolbar>
                <div class="w-full sm:w-64">
                    <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('flex.search')" :aria-label="__('ui.search')" />
                </div>
                <div class="w-full sm:w-48">
                    <x-ui.select wire:model.live="etat" :aria-label="__('flex.state')">
                        @foreach (['valables', 'en_attente', 'expires', 'annules', ''] as $e)
                            <option value="{{ $e }}">{{ __('flex.filters.'.($e ?: 'all')) }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
            </x-slot:toolbar>
            <x-slot:head>
                <x-ui.th>{{ __('flex.columns.client') }}</x-ui.th>
                <x-ui.th>{{ __('flex.columns.carnet') }}</x-ui.th>
                <x-ui.th>{{ __('flex.columns.days') }}</x-ui.th>
                <x-ui.th>{{ __('flex.columns.validity') }}</x-ui.th>
                <x-ui.th>{{ __('flex.columns.piece') }}</x-ui.th>
                <x-ui.th>{{ __('flex.state') }}</x-ui.th>
                <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
            </x-slot:head>
            @forelse ($this->carnets as $c)
                @php $statut = $c->statut(); $pct = $c->journees > 0 ? (int) round(100 * $c->journeesRestantes() / $c->journees) : 0; @endphp
                <tr wire:key="carnet-{{ $c->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                    <x-ui.td><a href="{{ route('clients.show', $c->client_id) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $c->client->raison_sociale }}</a></x-ui.td>
                    <x-ui.td>
                        <button type="button" wire:click="voir({{ $c->id }})" class="text-left hover:text-primary-700 dark:hover:text-primary-300">{{ $c->nom }}</button>
                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('flex.sold_on', ['date' => Fmt::date($c->created_at)]) }} · @money($c->prix_ht) {{ __('flex.ht') }}</p>
                    </x-ui.td>
                    <x-ui.td class="min-w-40">
                        <div class="flex items-center justify-between text-sm tabular">
                            <span class="font-semibold">{{ $c->journeesRestantes() }} / {{ $c->journees }}</span>
                            @if ($c->demi_journees_salle > 0)
                                <span class="text-xs text-ink-muted dark:text-slate-400" title="{{ __('flex.salle_left_title') }}">{{ __('flex.salle_short', ['reste' => $c->salleRestantes(), 'total' => $c->demi_journees_salle]) }}</span>
                            @endif
                        </div>
                        <div class="mt-1 h-1.5 rounded-full bg-slate-100 dark:bg-white/10" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('flex.columns.days') }}">
                            <div class="h-1.5 rounded-full bg-primary-500" style="width: {{ $pct }}%"></div>
                        </div>
                    </x-ui.td>
                    <x-ui.td class="whitespace-nowrap tabular text-sm">
                        @if ($c->active_le)
                            {{ Fmt::date($c->active_le) }} – {{ Fmt::date($c->expire_le) }}
                        @else
                            <span class="text-ink-muted dark:text-slate-400">{{ trans_choice('flex.validity_pending', $c->validite_mois, ['count' => $c->validite_mois]) }}</span>
                        @endif
                    </x-ui.td>
                    <x-ui.td>
                        @if ($c->facture)
                            <a href="{{ route('factures.show', $c->facture_id) }}" wire:navigate class="font-mono text-xs hover:text-primary-700 dark:hover:text-primary-300">{{ $c->facture->numero }}</a>
                        @elseif ($c->offert)
                            <x-ui.badge color="primary" icon="gift">{{ __('flex.free') }}</x-ui.badge>
                        @endif
                    </x-ui.td>
                    <x-ui.td><x-ui.badge :color="$c->couleur()" dot>{{ __('flex.statuts.'.$statut) }}</x-ui.badge></x-ui.td>
                    <x-ui.td align="right">
                        <x-ui.dropdown width="w-52">
                            <x-slot:trigger>
                                <x-ui.button variant="ghost" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions').' — '.$c->nom" />
                            </x-slot:trigger>
                            <x-ui.dropdown-item icon="eye" wire:click="voir({{ $c->id }})">{{ __('flex.details') }}</x-ui.dropdown-item>
                            @if ($canVendre && $statut === Carnet::EN_ATTENTE)
                                <x-ui.dropdown-item icon="play-circle" wire:click="activerMaintenant({{ $c->id }})" wire:confirm="{{ __('flex.activate_confirm') }}">{{ __('flex.activate') }}</x-ui.dropdown-item>
                            @endif
                            @can('prolonger', $c)
                                <x-ui.dropdown-item icon="calendar-days" wire:click="demanderProlongation({{ $c->id }})">{{ __('flex.extend') }}</x-ui.dropdown-item>
                            @endcan
                        </x-ui.dropdown>
                    </x-ui.td>
                </tr>
            @empty
                <tr>
                    <td colspan="7">
                        <x-ui.empty-state :title="__('flex.empty_title')" :description="__('flex.empty_text')" illustration="desk">
                            @if ($canVendre)
                                <x-ui.button icon="plus" wire:click="nouvelleVente">{{ __('flex.sell') }}</x-ui.button>
                            @endif
                        </x-ui.empty-state>
                    </td>
                </tr>
            @endforelse
        </x-ui.table>
    @else
        <x-ui.table :paginator="$this->types">
            <x-slot:head>
                <x-ui.th>{{ __('flex.type_fields.nom') }}</x-ui.th>
                <x-ui.th align="right">{{ __('flex.type_fields.journees') }}</x-ui.th>
                <x-ui.th align="right">{{ __('flex.type_fields.demiJourneesSalle') }}</x-ui.th>
                <x-ui.th align="right">{{ __('flex.type_fields.prix') }}</x-ui.th>
                <x-ui.th align="right">{{ __('flex.per_day') }}</x-ui.th>
                <x-ui.th>{{ __('flex.type_fields.validiteMois') }}</x-ui.th>
                <x-ui.th align="right">{{ __('flex.sold_count') }}</x-ui.th>
                <x-ui.th>{{ __('flex.type_fields.actif') }}</x-ui.th>
                @if ($canGerer)
                    <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
                @endif
            </x-slot:head>
            @forelse ($this->types as $t)
                <tr wire:key="type-{{ $t->id }}" @class(['transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2', 'opacity-60' => ! $t->actif])>
                    <x-ui.td class="font-semibold">{{ $t->nom }}</x-ui.td>
                    <x-ui.td align="right" class="tabular">{{ $t->journees }}</x-ui.td>
                    <x-ui.td align="right" class="tabular">{{ $t->demi_journees_salle ?: '—' }}</x-ui.td>
                    <x-ui.td align="right" class="whitespace-nowrap font-semibold tabular">@money($t->prix)</x-ui.td>
                    <x-ui.td align="right" class="whitespace-nowrap tabular text-ink-muted dark:text-slate-400">@money($t->prixJournee())</x-ui.td>
                    <x-ui.td>{{ trans_choice('flex.months', $t->validite_mois, ['count' => $t->validite_mois]) }}</x-ui.td>
                    <x-ui.td align="right" class="tabular">{{ $t->carnets_count }}</x-ui.td>
                    <x-ui.td><x-ui.badge :color="$t->actif ? 'success' : 'neutral'" dot>{{ $t->actif ? __('flex.active') : __('flex.inactive') }}</x-ui.badge></x-ui.td>
                    @if ($canGerer)
                        <x-ui.td align="right">
                            <x-ui.dropdown width="w-44">
                                <x-slot:trigger>
                                    <x-ui.button variant="ghost" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions').' — '.$t->nom" />
                                </x-slot:trigger>
                                <x-ui.dropdown-item icon="pencil-square" wire:click="modifierType({{ $t->id }})">{{ __('ui.edit') }}</x-ui.dropdown-item>
                                @if ($t->carnets_count === 0)
                                    <x-ui.dropdown-item icon="trash" tone="danger" wire:click="supprimerType({{ $t->id }})" wire:confirm="{{ __('flex.delete_type_confirm', ['nom' => $t->nom]) }}">{{ __('ui.delete') }}</x-ui.dropdown-item>
                                @endif
                            </x-ui.dropdown>
                        </x-ui.td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="9"><x-ui.empty-state :title="__('flex.types_empty')" illustration="desk" /></td></tr>
            @endforelse
        </x-ui.table>
        <p class="mt-3 flex items-start gap-2 text-xs text-ink-muted dark:text-slate-400">
            <x-heroicon-o-information-circle class="size-4 shrink-0" aria-hidden="true" />{{ __('flex.types_hint') }}
        </p>
    @endif

    {{-- Tiroir : vente --}}
    @if ($canVendre)
        <x-ui.drawer wire:model="showVente" :title="__('flex.sell')" :description="__('flex.sell_hint')">
            <form id="vente-form" wire:submit="vendre" class="space-y-5">
                <x-ui.field :label="__('flex.fields.venteClient')" for="venteClient" required error="venteClient">
                    <x-ui.select id="venteClient" wire:model="venteClient">
                        <option value="">{{ __('flex.choose_client') }}</option>
                        @foreach ($this->clients as $c)
                            <option value="{{ $c->id }}">{{ $c->raison_sociale }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('flex.fields.venteType')" for="venteType" required error="venteType">
                    <x-ui.select id="venteType" wire:model.live="venteType">
                        <option value="">{{ __('flex.choose_type') }}</option>
                        @foreach ($this->catalogue as $t)
                            <option value="{{ $t->id }}">{{ $t->nom }} — {{ Fmt::money($t->prix) }} {{ __('flex.ht') }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                @if ($typeVendu)
                    <dl class="grid grid-cols-2 gap-3 rounded-xl bg-primary-50/70 px-4 py-3 text-sm dark:bg-primary-400/10">
                        <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('flex.type_fields.journees') }}</dt><dd class="font-semibold">{{ $typeVendu->journees }}</dd></div>
                        <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('flex.type_fields.demiJourneesSalle') }}</dt><dd class="font-semibold">{{ $typeVendu->demi_journees_salle ?: '—' }}</dd></div>
                        <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('flex.type_fields.validiteMois') }}</dt><dd class="font-semibold">{{ trans_choice('flex.months', $typeVendu->validite_mois, ['count' => $typeVendu->validite_mois]) }}</dd></div>
                        <div><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('flex.type_fields.prix') }}</dt><dd class="font-semibold tabular">{{ $offert ? __('flex.free') : Fmt::money($typeVendu->prix) }}</dd></div>
                    </dl>
                @endif
                <x-ui.checkbox id="activer" wire:model="activer" :label="__('flex.fields.activer')" :description="__('flex.activer_hint')" />
                @if ($canGerer)
                    <x-ui.checkbox id="offert" wire:model.live="offert" :label="__('flex.fields.offert')" :description="__('flex.offert_hint')" />
                @endif
                <p class="flex items-start gap-2 text-xs text-ink-muted dark:text-slate-400">
                    <x-heroicon-o-information-circle class="size-4 shrink-0" aria-hidden="true" />{{ $offert ? __('flex.offert_note') : __('flex.invoice_note') }}
                </p>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="vente-form" icon="check" loading="vendre">{{ $offert ? __('flex.give') : __('flex.sell_invoice') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endif

    {{-- Tiroir : détail d'un carnet --}}
    <x-ui.drawer wire:model="showDetail" :title="$this->detail?->nom ?? __('flex.details')" :description="$this->detail?->client->raison_sociale">
        @if ($d = $this->detail)
            <dl class="mb-5 grid grid-cols-2 gap-3 text-sm">
                <div class="rounded-xl bg-slate-50 px-4 py-3 dark:bg-white/5"><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('flex.columns.days') }}</dt><dd class="font-semibold tabular">{{ $d->journeesRestantes() }} / {{ $d->journees }}</dd></div>
                <div class="rounded-xl bg-slate-50 px-4 py-3 dark:bg-white/5"><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('flex.type_fields.demiJourneesSalle') }}</dt><dd class="font-semibold tabular">{{ $d->demi_journees_salle ? $d->salleRestantes().' / '.$d->demi_journees_salle : '—' }}</dd></div>
                <div class="rounded-xl bg-slate-50 px-4 py-3 dark:bg-white/5"><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('flex.columns.validity') }}</dt><dd class="font-semibold tabular">{{ $d->active_le ? Fmt::date($d->active_le).' – '.Fmt::date($d->expire_le) : __('flex.statuts.en_attente') }}</dd></div>
                <div class="rounded-xl bg-slate-50 px-4 py-3 dark:bg-white/5"><dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('flex.state') }}</dt><dd><x-ui.badge :color="$d->couleur()" dot>{{ __('flex.statuts.'.$d->statut()) }}</x-ui.badge></dd></div>
            </dl>
            <h3 class="mb-2 text-sm font-semibold">{{ __('flex.history') }}</h3>
            <ul class="divide-y divide-slate-100 rounded-xl border border-slate-100 dark:divide-white/5 dark:border-white/5">
                @forelse ($d->passages as $p)
                    <li @class(['flex items-center gap-3 px-4 py-2.5 text-sm', 'opacity-50 line-through' => $p->estAnnule()]) wire:key="hist-{{ $p->id }}">
                        <span class="w-24 tabular">{{ Fmt::date($p->date) }}</span>
                        <span class="flex-1">
                            @if ($p->type === 'salle')
                                {{ trans_choice('flex.salle_passage', $p->quantite, ['count' => $p->quantite, 'salle' => $p->reservation?->salle->nom ?? '']) }}
                            @else
                                {{ __('flex.day_passage') }} · {{ __('flex.origins.'.$p->origine) }}@if ($p->arrive_a) · {{ __('flex.arrived_at', ['heure' => $p->arrive_a->format('H:i')]) }}@endif
                            @endif
                        </span>
                        @if ($canPointer && $p->type === 'journee' && ! $p->estAnnule())
                            <x-ui.button size="icon" variant="ghost" icon="x-mark" :aria-label="__('flex.cancel_passage')" wire:click="annulerPassage({{ $p->id }})" wire:confirm="{{ __('flex.cancel_passage_confirm') }}" />
                        @endif
                    </li>
                @empty
                    <li class="px-4 py-3 text-sm text-ink-muted dark:text-slate-400">{{ __('flex.history_empty') }}</li>
                @endforelse
            </ul>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.close') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>

    <x-ui.modal wire:model="showProlongation" :title="__('flex.extend')" icon="calendar-days">
        <x-ui.field :label="__('flex.fields.jusquAu')" for="jusquAu" required error="jusquAu">
            <x-ui.input id="jusquAu" type="date" wire:model="jusquAu" />
        </x-ui.field>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button icon="check" wire:click="prolonger" loading="prolonger">{{ __('flex.extend') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Tiroir : modèle de carnet --}}
    @if ($canGerer)
        <x-ui.drawer wire:model="showType" :title="$typeId ? __('flex.edit_type') : __('flex.new_type')" :description="__('flex.type_hint')">
            <form id="type-form" wire:submit="enregistrerType" class="space-y-5">
                <x-ui.field :label="__('flex.type_fields.nom')" for="nom" required>
                    <x-ui.input id="nom" wire:model="nom" maxlength="80" :placeholder="__('flex.nom_placeholder')" />
                </x-ui.field>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('flex.type_fields.journees')" for="journees" required>
                        <x-ui.input id="journees" type="number" min="1" max="365" wire:model="journees" />
                    </x-ui.field>
                    <x-ui.field :label="__('flex.type_fields.demiJourneesSalle')" for="demiJourneesSalle" required :hint="__('flex.salle_hint')">
                        <x-ui.input id="demiJourneesSalle" type="number" min="0" max="200" wire:model="demiJourneesSalle" />
                    </x-ui.field>
                    <x-ui.field :label="__('flex.type_fields.prix')" for="prix" required :hint="__('flex.price_hint')">
                        <x-ui.input id="prix" wire:model="prix" inputmode="decimal" suffix="TND" placeholder="0,000" />
                    </x-ui.field>
                    <x-ui.field :label="__('flex.type_fields.validiteMois')" for="validiteMois" required :hint="__('flex.validity_hint')">
                        <x-ui.input id="validiteMois" type="number" min="1" max="24" wire:model="validiteMois" :suffix="__('parametres.months')" />
                    </x-ui.field>
                </div>
                <x-ui.checkbox id="actif" wire:model="actif" :label="__('flex.type_fields.actif')" :description="__('flex.active_hint')" />
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="type-form" icon="check" loading="enregistrerType">{{ __('ui.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endif
</div>
