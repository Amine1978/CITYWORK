@php $page = $this->visiteurs; @endphp
<div>
    <x-ui.page-header :title="__('visiteurs.title')" :description="__('visiteurs.description')" icon="identification">
        <x-slot:actions>
            <x-ui.button icon="user-plus" wire:click="nouvelleArrivee">{{ __('visiteurs.arrivee') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-ui.stat :label="__('visiteurs.stats.presents')" :value="(string) $stats['presents']" icon="user-group" :tone="$stats['presents'] > 0 ? 'amber' : 'success'" />
        <x-ui.stat :label="__('visiteurs.stats.attendus')" :value="(string) $stats['attendus']" icon="clock" tone="primary" />
        <x-ui.stat :label="__('visiteurs.stats.jour')" :value="(string) $stats['jour']" icon="identification" tone="night" />
        <x-ui.stat :label="__('visiteurs.stats.mois')" :value="(string) $stats['mois']" icon="calendar-days" tone="night" />
    </div>

    <div class="mb-4 flex flex-wrap gap-2" role="group" aria-label="{{ __('visiteurs.fields.statut') }}">
        @foreach (['jour', 'presents', 'attendus', 'historique'] as $v)
            <button type="button" wire:click="$set('vue', '{{ $v }}')" aria-pressed="{{ $vue === $v ? 'true' : 'false' }}"
                @class(['rounded-full px-3.5 py-1.5 text-sm font-medium transition duration-150',
                    'bg-primary-600 text-white shadow-sm' => $vue === $v,
                    'bg-white text-ink-muted ring-1 ring-slate-200 hover:text-ink dark:bg-white/5 dark:text-slate-300 dark:ring-white/10' => $vue !== $v])>
                {{ __('visiteurs.vues.'.$v) }}
            </button>
        @endforeach
    </div>

    <x-ui.table :paginator="$page" blocs>
        <x-slot:toolbar>
            <div class="w-full sm:w-64">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('visiteurs.placeholders.recherche')" :aria-label="__('ui.search')" />
            </div>
            @if ($vue === 'historique')
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <label for="du" class="text-ink-muted dark:text-slate-400">{{ __('visiteurs.du') }}</label>
                    <x-ui.input id="du" type="date" wire:model.live="du" class="w-40" />
                    <label for="au" class="text-ink-muted dark:text-slate-400">{{ __('visiteurs.au') }}</label>
                    <x-ui.input id="au" type="date" wire:model.live="au" class="w-40" />
                    @if ($canExport)
                        <x-ui.button variant="secondary" icon="arrow-down-tray" wire:click="export" loading="export">{{ __('visiteurs.actions.export') }}</x-ui.button>
                    @endif
                </div>
                @error('au')<p class="w-full text-xs font-medium text-red-700 dark:text-red-300" role="alert">{{ $message }}</p>@enderror
            @endif
        </x-slot:toolbar>
        <x-slot:head>
            <x-ui.th>{{ __('visiteurs.fields.nom') }}</x-ui.th>
            <x-ui.th class="hidden md:table-cell">{{ __('visiteurs.fields.client_id') }}</x-ui.th>
            <x-ui.th>{{ __('visiteurs.fields.statut') }}</x-ui.th>
            <x-ui.th class="hidden sm:table-cell">{{ __('visiteurs.fields.arrive_le') }}</x-ui.th>
            <x-ui.th class="hidden lg:table-cell">{{ __('visiteurs.fields.parti_le') }}</x-ui.th>
            <x-ui.th class="hidden xl:table-cell">{{ __('visiteurs.fields.badge') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>
        @forelse ($page as $v)
            <tr wire:key="vis-{{ $v->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td class="min-w-48">
                    <p class="font-semibold">{{ $v->nom }}</p>
                    <p class="text-xs text-ink-muted dark:text-slate-400">{{ collect([$v->societe, $v->motif, $v->pieceMasquee()])->filter()->join(' · ') ?: '—' }}</p>
                    <p class="text-xs text-ink-muted md:hidden dark:text-slate-400">{{ $v->client?->raison_sociale ?? __('visiteurs.centre') }}</p>
                </x-ui.td>
                <x-ui.td class="hidden md:table-cell">
                    {{ $v->client?->raison_sociale ?? __('visiteurs.centre') }}
                    @if ($v->annonce_par)<p class="text-xs text-ink-muted dark:text-slate-400">{{ __('visiteurs.par_client') }}</p>@endif
                </x-ui.td>
                <x-ui.td>
                    <x-ui.badge :color="$v->statutColor()" dot>{{ $v->statutLabel() }}</x-ui.badge>
                    @if ($v->statut === 'present' || $v->statut === 'parti')
                        <p class="mt-1 text-xs {{ $v->notifie_le ? 'text-emerald-700 dark:text-emerald-300' : 'text-ink-muted dark:text-slate-400' }}">{{ $v->notifie_le ? __('visiteurs.notifie') : __('visiteurs.non_notifie') }}</p>
                    @endif
                </x-ui.td>
                <x-ui.td class="hidden whitespace-nowrap tabular sm:table-cell">
                    @if ($v->arrive_le)
                        {{ $v->arrive_le->isToday() ? $v->arrive_le->format('H:i') : $v->arrive_le->format('d/m/Y H:i') }}
                    @elseif ($v->attendu_le)
                        <span class="text-ink-muted dark:text-slate-400">{{ __('visiteurs.statuts.annonce') }} {{ $v->attendu_le->isToday() ? $v->attendu_le->format('H:i') : $v->attendu_le->format('d/m/Y H:i') }}</span>
                    @endif
                </x-ui.td>
                <x-ui.td class="hidden whitespace-nowrap tabular lg:table-cell">{{ $v->parti_le?->format($v->parti_le->isToday() ? 'H:i' : 'd/m/Y H:i') ?? '—' }}</x-ui.td>
                <x-ui.td class="hidden font-mono text-sm xl:table-cell">{{ $v->badgeLibelle() ?? '—' }}</x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap">
                    @if ($v->statut === 'annonce' || $v->statut === 'absent')
                        <x-ui.button size="sm" icon="check" wire:click="accueillir({{ $v->id }})">{{ __('visiteurs.actions.arrive') }}</x-ui.button>
                    @endif
                    @if ($v->statut === 'annonce')
                        <x-ui.button variant="ghost" size="sm" icon="x-mark" wire:click="annuler({{ $v->id }})" wire:confirm="{{ __('visiteurs.portal.annuler_confirm', ['nom' => $v->nom]) }}">{{ __('visiteurs.actions.annuler') }}</x-ui.button>
                    @endif
                    @if ($v->statut === 'present')
                        <x-ui.button variant="secondary" size="sm" icon="arrow-right-start-on-rectangle" wire:click="depart({{ $v->id }})">{{ __('visiteurs.actions.depart') }}</x-ui.button>
                    @endif
                    @if ($v->badge !== null)
                        <x-ui.button variant="ghost" size="sm" icon="printer" :href="route('visiteurs.badge', $v)" target="_blank">{{ __('visiteurs.actions.badge') }}</x-ui.button>
                    @endif
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="7"><x-ui.empty-state :title="__('visiteurs.empty')" :description="__('visiteurs.empty_hint')" :illustration="$search !== '' ? 'search' : 'desk'" /></td></tr>
        @endforelse
    </x-ui.table>

    <x-ui.drawer wire:model="showForm" :title="$annonceId ? __('visiteurs.arrivee_annonce.title', ['nom' => $nom]) : __('visiteurs.arrivee')" :description="$annonceId ? __('visiteurs.arrivee_annonce.description') : __('visiteurs.arrivee_hint')">
        <form id="visiteur-form" wire:submit="enregistrer" class="space-y-5">
            <x-ui.field :label="__('visiteurs.fields.client_id')" for="vis-client" error="client_id">
                <x-ui.select id="vis-client" wire:model.live="client_id">
                    <option value="">{{ __('visiteurs.centre') }}</option>
                    @foreach ($this->clients as $c)
                        <option value="{{ $c->id }}">{{ $c->raison_sociale }}</option>
                    @endforeach
                </x-ui.select>
            </x-ui.field>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field :label="__('visiteurs.fields.nom')" for="vis-nom" error="nom" required>
                    <x-ui.input id="vis-nom" wire:model="nom" maxlength="120" autocomplete="off" />
                </x-ui.field>
                <x-ui.field :label="__('visiteurs.fields.societe')" for="vis-societe" error="societe">
                    <x-ui.input id="vis-societe" wire:model="societe" maxlength="120" autocomplete="off" />
                </x-ui.field>
                <x-ui.field :label="__('visiteurs.fields.telephone')" for="vis-tel" error="telephone">
                    <x-ui.input id="vis-tel" type="tel" wire:model="telephone" maxlength="30" autocomplete="off" />
                </x-ui.field>
                <x-ui.field :label="__('visiteurs.fields.motif')" for="vis-motif" error="motif">
                    <x-ui.input id="vis-motif" wire:model="motif" maxlength="200" :placeholder="__('visiteurs.placeholders.motif')" />
                </x-ui.field>
            </div>
            <fieldset class="grid gap-4 sm:grid-cols-5">
                <legend class="sr-only">{{ __('visiteurs.fields.piece_type') }}</legend>
                <x-ui.field :label="__('visiteurs.fields.piece_type')" for="vis-piece-type" error="piece_type" class="sm:col-span-2">
                    <x-ui.select id="vis-piece-type" wire:model="piece_type">
                        @foreach (\App\Models\Visiteur::PIECES as $p)
                            <option value="{{ $p }}">{{ __('visiteurs.pieces.'.$p) }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('visiteurs.fields.piece_numero')" for="vis-piece" error="piece_numero" class="sm:col-span-3" :hint="__('visiteurs.piece_hint', ['mois' => $conservation])">
                    <x-ui.input id="vis-piece" wire:model="piece_numero" maxlength="30" autocomplete="off" />
                </x-ui.field>
            </fieldset>
            <x-ui.checkbox id="vis-notifier" wire:model="notifier" :disabled="$choisi === null || $canauxChoisi === []" :label="__('visiteurs.notifier')"
                :description="$choisi === null ? null : ($canauxChoisi !== [] ? __('visiteurs.notifier_canaux', ['canaux' => $this->canauxTexte($canauxChoisi)]) : __('visiteurs.notifier_aucun'))" />
            <x-ui.checkbox id="vis-imprimer" wire:model="imprimer" :label="__('visiteurs.imprimer_badge')" />
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="visiteur-form" icon="check" loading="enregistrer">{{ __('visiteurs.actions.arrive') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
