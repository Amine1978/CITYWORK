@php use App\Support\Fmt; @endphp
<div>
    <x-ui.page-header :title="__('services.title')" :description="__('services.description')" icon="shopping-bag">
        <x-slot:actions>
            @if ($onglet === 'consommations' && $canSaisir)
                <x-ui.button icon="plus" wire:click="nouvelleConso">{{ __('services.new_conso') }}</x-ui.button>
            @elseif ($onglet === 'catalogue' && $canCatalogue)
                <x-ui.button icon="plus" wire:click="nouveauService">{{ __('services.new_service') }}</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="{{ __('services.stats_label') }}">
        <x-ui.stat :label="__('services.stats.pending')" :value="$stats['nombre']" icon="clock" tone="amber" :hint="__('services.stats.pending_hint')" />
        <x-ui.stat :label="__('services.stats.amount')" :value="Fmt::money($stats['total'])" icon="banknotes" tone="night" :hint="__('services.stats.amount_hint')" />
        <x-ui.stat :label="__('services.stats.clients')" :value="$stats['clients']" icon="users" :hint="__('services.stats.clients_hint')" />
        <x-ui.stat :label="__('services.stats.catalogue')" :value="$stats['services']" icon="shopping-bag" tone="success" :hint="__('services.stats.catalogue_hint')" />
    </section>

    <div class="mb-4 flex gap-1 overflow-x-auto rounded-xl bg-slate-100 p-1 sm:inline-flex dark:bg-white/5" role="tablist" aria-label="{{ __('services.title') }}">
        @foreach (['consommations' => 'list-bullet', 'catalogue' => 'squares-2x2'] as $key => $icon)
            <button type="button" role="tab" aria-selected="{{ $onglet === $key ? 'true' : 'false' }}" wire:click="$set('onglet', '{{ $key }}')"
                @class([
                    'inline-flex flex-1 items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold whitespace-nowrap transition duration-150 sm:flex-none',
                    'bg-white text-ink shadow-sm dark:bg-white/10 dark:text-white' => $onglet === $key,
                    'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $onglet !== $key,
                ])>
                <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-4.5" aria-hidden="true" />{{ __('services.tabs.'.$key) }}
            </button>
        @endforeach
    </div>

    @if ($onglet === 'consommations')
        @if ($this->attente !== [])
            <x-ui.card :title="__('services.pending_title')" :description="__('services.pending_text')" class="mb-6">
                <ul class="divide-y divide-slate-100 dark:divide-white/5">
                    @foreach ($this->attente as $l)
                        <li class="flex flex-wrap items-center gap-3 py-3" wire:key="att-{{ $l['client_id'] }}">
                            <div class="min-w-0 flex-1">
                                <button type="button" wire:click="$set('clientFiltre', '{{ $l['client_id'] }}')" class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $l['client']?->raison_sociale }}</button>
                                <p class="text-xs text-ink-muted dark:text-slate-400">
                                    {{ trans_choice('services.count', $l['nombre'], ['count' => $l['nombre']]) }}
                                    · {{ $l['premiere'] === $l['derniere'] ? Fmt::date($l['premiere']) : __('services.from_to', ['du' => Fmt::date($l['premiere']), 'au' => Fmt::date($l['derniere'])]) }}
                                </p>
                            </div>
                            <span class="font-semibold tabular">{{ Fmt::money($l['total']) }} <span class="text-xs font-normal text-ink-muted">{{ __('services.ht') }}</span></span>
                            @if ($canFacturer)
                                <x-ui.button size="sm" variant="secondary" icon="document-plus" wire:click="confirmerFacturation({{ $l['client_id'] }})">{{ __('services.invoice_now') }}</x-ui.button>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <p class="mt-3 flex items-start gap-2 text-xs text-ink-muted dark:text-slate-400">
                    <x-heroicon-o-information-circle class="size-4 shrink-0" aria-hidden="true" />{{ __('services.with_subscription_hint') }}
                </p>
            </x-ui.card>
        @endif

        <x-ui.table :paginator="$this->consommations">
            <x-slot:toolbar>
                <div class="w-full sm:w-64">
                    <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('services.search')" :aria-label="__('ui.search')" />
                </div>
                <div class="w-full sm:w-56">
                    <x-ui.select wire:model.live="clientFiltre" :aria-label="__('services.fields.client_id')">
                        <option value="">{{ __('services.all_clients') }}</option>
                        @foreach ($this->clients as $c)
                            <option value="{{ $c->id }}">{{ $c->raison_sociale }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
                <div class="w-full sm:w-44">
                    <x-ui.select wire:model.live="etat" :aria-label="__('services.state')">
                        <option value="a_facturer">{{ __('services.states.a_facturer') }}</option>
                        <option value="facturees">{{ __('services.states.facturees') }}</option>
                        <option value="">{{ __('services.states.all') }}</option>
                    </x-ui.select>
                </div>
            </x-slot:toolbar>

            <x-slot:head>
                <x-ui.th>{{ __('services.fields.date') }}</x-ui.th>
                <x-ui.th>{{ __('services.fields.client_id') }}</x-ui.th>
                <x-ui.th>{{ __('services.fields.service_id') }}</x-ui.th>
                <x-ui.th align="right">{{ __('services.fields.quantite') }}</x-ui.th>
                <x-ui.th align="right">{{ __('services.amount_ht') }}</x-ui.th>
                <x-ui.th>{{ __('services.state') }}</x-ui.th>
                <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
            </x-slot:head>

            @forelse ($this->consommations as $c)
                <tr wire:key="conso-{{ $c->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                    <x-ui.td class="whitespace-nowrap tabular">{{ Fmt::date($c->date) }}</x-ui.td>
                    <x-ui.td><a href="{{ route('clients.show', $c->client_id) }}" wire:navigate class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $c->client->raison_sociale }}</a></x-ui.td>
                    <x-ui.td>
                        <p>{{ $c->designation }}</p>
                        @if ($c->note)<p class="max-w-xs truncate text-xs text-ink-muted dark:text-slate-400">{{ $c->note }}</p>@endif
                    </x-ui.td>
                    <x-ui.td align="right" class="whitespace-nowrap tabular">{{ $c->quantite }} {{ $c->unite }} × @money($c->prix_unitaire)</x-ui.td>
                    <x-ui.td align="right" class="whitespace-nowrap font-semibold tabular">@money($c->montant())</x-ui.td>
                    <x-ui.td>
                        @if ($c->facture)
                            <a href="{{ route('factures.show', $c->facture_id) }}" wire:navigate><x-ui.badge color="success" icon="document-check">{{ $c->facture->numero }}</x-ui.badge></a>
                        @else
                            <x-ui.badge color="warning" dot>{{ __('services.states.pending_one') }}</x-ui.badge>
                        @endif
                    </x-ui.td>
                    <x-ui.td align="right">
                        @if ($canSaisir && ! $c->facture_id)
                            <x-ui.dropdown width="w-44">
                                <x-slot:trigger>
                                    <x-ui.button variant="ghost" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions').' — '.$c->designation" />
                                </x-slot:trigger>
                                <x-ui.dropdown-item icon="pencil-square" wire:click="modifierConso({{ $c->id }})">{{ __('ui.edit') }}</x-ui.dropdown-item>
                                <x-ui.dropdown-item icon="trash" tone="danger" wire:click="confirmerSuppression({{ $c->id }})">{{ __('ui.delete') }}</x-ui.dropdown-item>
                            </x-ui.dropdown>
                        @endif
                    </x-ui.td>
                </tr>
            @empty
                <tr>
                    <td colspan="7">
                        <x-ui.empty-state :title="__('services.empty_title')" :description="__('services.empty_text')" illustration="desk">
                            @if ($canSaisir)
                                <x-ui.button icon="plus" wire:click="nouvelleConso">{{ __('services.new_conso') }}</x-ui.button>
                            @endif
                        </x-ui.empty-state>
                    </td>
                </tr>
            @endforelse
        </x-ui.table>
    @else
        <x-ui.table :paginator="$this->services">
            <x-slot:toolbar>
                <div class="w-full sm:w-72">
                    <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('services.search_catalogue')" :aria-label="__('ui.search')" />
                </div>
            </x-slot:toolbar>
            <x-slot:head>
                <x-ui.th>{{ __('services.catalogue_fields.nom') }}</x-ui.th>
                <x-ui.th>{{ __('services.catalogue_fields.unite') }}</x-ui.th>
                <x-ui.th align="right">{{ __('services.catalogue_fields.prixService') }}</x-ui.th>
                <x-ui.th align="right">{{ __('services.uses') }}</x-ui.th>
                <x-ui.th>{{ __('services.catalogue_fields.actif') }}</x-ui.th>
                @if ($canCatalogue)
                    <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
                @endif
            </x-slot:head>
            @forelse ($this->services as $s)
                <tr wire:key="service-{{ $s->id }}" @class(['transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2', 'opacity-60' => ! $s->actif])>
                    <x-ui.td class="font-semibold">{{ $s->nom }}</x-ui.td>
                    <x-ui.td class="text-ink-muted dark:text-slate-400">{{ $s->unite }}</x-ui.td>
                    <x-ui.td align="right" class="whitespace-nowrap font-semibold tabular">@money($s->prix_unitaire)</x-ui.td>
                    <x-ui.td align="right" class="tabular">{{ $s->consommations_count }}</x-ui.td>
                    <x-ui.td>
                        @if ($s->actif)
                            <x-ui.badge color="success" dot>{{ __('services.active') }}</x-ui.badge>
                        @else
                            <x-ui.badge color="neutral" dot>{{ __('services.inactive') }}</x-ui.badge>
                        @endif
                    </x-ui.td>
                    @if ($canCatalogue)
                        <x-ui.td align="right">
                            <x-ui.dropdown width="w-48">
                                <x-slot:trigger>
                                    <x-ui.button variant="ghost" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions').' — '.$s->nom" />
                                </x-slot:trigger>
                                <x-ui.dropdown-item icon="pencil-square" wire:click="modifierService({{ $s->id }})">{{ __('ui.edit') }}</x-ui.dropdown-item>
                                <x-ui.dropdown-item :icon="$s->actif ? 'pause-circle' : 'play-circle'" wire:click="basculerActif({{ $s->id }})">{{ $s->actif ? __('services.disable') : __('services.enable') }}</x-ui.dropdown-item>
                                @if ($s->consommations_count === 0)
                                    <x-ui.dropdown-item icon="trash" tone="danger" wire:click="supprimerService({{ $s->id }})" wire:confirm="{{ __('services.delete_service_confirm', ['nom' => $s->nom]) }}">{{ __('ui.delete') }}</x-ui.dropdown-item>
                                @endif
                            </x-ui.dropdown>
                        </x-ui.td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="6">
                        <x-ui.empty-state :title="__('services.catalogue_empty')" illustration="desk">
                            @if ($canCatalogue)
                                <x-ui.button icon="plus" wire:click="nouveauService">{{ __('services.new_service') }}</x-ui.button>
                            @endif
                        </x-ui.empty-state>
                    </td>
                </tr>
            @endforelse
        </x-ui.table>
        <p class="mt-3 flex items-start gap-2 text-xs text-ink-muted dark:text-slate-400">
            <x-heroicon-o-information-circle class="size-4 shrink-0" aria-hidden="true" />{{ __('services.catalogue_hint') }}
        </p>
    @endif

    {{-- Tiroir : consommation --}}
    @if ($canSaisir)
        <x-ui.drawer wire:model="showConso" :title="$consoId ? __('services.edit_conso') : __('services.new_conso')" :description="__('services.conso_hint')">
            <form id="conso-form" wire:submit="enregistrerConso" class="space-y-5">
                <x-ui.field :label="__('services.fields.client_id')" for="client_id" required>
                    <x-ui.select id="client_id" wire:model="client_id">
                        <option value="">{{ __('bureaux.choose_client') }}</option>
                        @foreach ($this->clients as $c)
                            <option value="{{ $c->id }}">{{ $c->raison_sociale }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('services.fields.service_id')" for="service_id" required>
                    <x-ui.select id="service_id" wire:model.live="service_id">
                        <option value="">{{ __('services.choose_service') }}</option>
                        @foreach ($this->catalogue as $s)
                            <option value="{{ $s->id }}">{{ $s->nom }} — {{ Fmt::money($s->prix_unitaire) }} / {{ $s->unite }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-ui.field :label="__('services.fields.date')" for="date" required>
                        <x-ui.input id="date" type="date" wire:model="date" />
                    </x-ui.field>
                    <x-ui.field :label="__('services.fields.quantite')" for="quantite" required>
                        <x-ui.input id="quantite" type="number" min="1" wire:model.live.debounce.300ms="quantite" />
                    </x-ui.field>
                    <x-ui.field :label="__('services.fields.prix')" for="prix" required>
                        <x-ui.input id="prix" wire:model.live.debounce.400ms="prix" inputmode="decimal" suffix="TND" placeholder="0,000" />
                    </x-ui.field>
                </div>
                <div class="flex items-center justify-between gap-3 rounded-xl bg-primary-50/70 px-4 py-3 text-sm dark:bg-primary-400/10" aria-live="polite">
                    <span class="text-primary-900 dark:text-primary-100">{{ __('services.amount_ht') }}</span>
                    <span class="font-semibold tabular text-primary-900 dark:text-primary-100">{{ $this->apercuMontant() ? Fmt::money($this->apercuMontant()) : '—' }}</span>
                </div>
                <x-ui.field :label="__('services.fields.note')" for="note">
                    <x-ui.input id="note" wire:model="note" maxlength="255" :placeholder="__('services.note_placeholder')" />
                </x-ui.field>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="conso-form" icon="check" loading="enregistrerConso">{{ __('ui.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>

        <x-ui.modal wire:model="showSuppression" :title="__('services.delete_conso_title')" icon="trash" tone="danger">
            <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('services.delete_conso_text') }}</p>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button variant="danger" wire:click="supprimer" loading="supprimer">{{ __('ui.delete') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    @if ($canFacturer)
        <x-ui.modal wire:model="showFacturer" :title="__('services.invoice_title')" icon="document-plus">
            @if ($a = $this->aFacturerPour)
                <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('services.invoice_text', ['client' => $a['client']->raison_sociale, 'nombre' => $a['nombre'], 'total' => Fmt::money($a['total'])]) }}</p>
            @endif
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="document-plus" wire:click="facturer" loading="facturer">{{ __('services.invoice_now') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    {{-- Tiroir : service du catalogue --}}
    @if ($canCatalogue)
        <x-ui.drawer wire:model="showService" :title="$serviceId ? __('services.edit_service') : __('services.new_service')" :description="__('services.service_hint')">
            <form id="service-form" wire:submit="enregistrerService" class="space-y-5">
                <x-ui.field :label="__('services.catalogue_fields.nom')" for="nom" required>
                    <x-ui.input id="nom" wire:model="nom" maxlength="80" :placeholder="__('services.nom_placeholder')" />
                </x-ui.field>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('services.catalogue_fields.unite')" for="unite" required :hint="__('services.unite_hint')">
                        <x-ui.input id="unite" wire:model="unite" maxlength="12" list="unites" placeholder="page" />
                        <datalist id="unites">
                            @foreach (__('services.unites') as $u)<option value="{{ $u }}"></option>@endforeach
                        </datalist>
                    </x-ui.field>
                    <x-ui.field :label="__('services.catalogue_fields.prixService')" for="prixService" required :hint="__('services.price_hint')">
                        <x-ui.input id="prixService" wire:model="prixService" inputmode="decimal" suffix="TND" placeholder="0,000" />
                    </x-ui.field>
                </div>
                <x-ui.checkbox id="actif" wire:model="actif" :label="__('services.catalogue_fields.actif')" :description="__('services.active_hint')" />
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="service-form" icon="check" loading="enregistrerService">{{ __('ui.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endif
</div>
