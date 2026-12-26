@php
    $courant = $this->courant;
    $etat = $courant?->etat();
@endphp
<div>
    <a href="{{ route('clients.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-muted hover:text-primary-700 dark:text-slate-400 dark:hover:text-primary-300">
        <x-heroicon-m-arrow-left class="size-4" aria-hidden="true" />{{ __('clients.back') }}
    </a>

    {{-- En-tête --}}
    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div class="flex min-w-0 items-center gap-4">
            <span class="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-night-600 font-display text-lg font-bold text-white shadow-soft dark:bg-night-500">{{ $client->initials() }}</span>
            <div class="min-w-0">
                <h1 class="truncate font-display text-2xl font-bold text-ink sm:text-3xl dark:text-white">{{ $client->raison_sociale }}</h1>
                <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-ink-muted dark:text-slate-400">
                    <x-ui.badge color="neutral" icon="hashtag">{{ __('clients.account', ['compte' => $client->compte_comptable]) }}</x-ui.badge>
                    @if ($client->passager)<x-ui.badge icon="presentation-chart-bar">{{ __('salles.passenger') }}</x-ui.badge>@endif
                    @if ($courant)
                        <x-ui.badge :color="$etat->color()" dot>{{ $courant->etatLabel() }}</x-ui.badge>
                    @endif
                    @if ($this->courriersARemettre)
                        <x-ui.badge color="warning" icon="envelope">{{ trans_choice('courrier.waiting', $this->courriersARemettre, ['count' => $this->courriersARemettre]) }}</x-ui.badge>
                    @endif
                    @can('viewAny', \App\Models\Consommation::class)
                        @php $servicesEnAttente = \App\Models\Consommation::query()->aFacturer()->where('client_id', $client->id)->count(); @endphp
                        <a href="{{ route('services.index', ['client' => $client->id]) }}" wire:navigate>
                            <x-ui.badge :color="$servicesEnAttente ? 'warning' : 'neutral'" icon="shopping-bag">{{ $servicesEnAttente ? trans_choice('services.client_badge', $servicesEnAttente, ['count' => $servicesEnAttente]) : __('services.client_link') }}</x-ui.badge>
                        </a>
                    @endcan
                </div>
            </div>
        </div>
        @if ($canEdit || $canDelete || $canBill || $canQuote)
            <div class="flex flex-wrap items-center gap-2">
                @if ($canBill)
                    <x-ui.button variant="secondary" icon="document-currency-euro" wire:click="confirmBill" loading="confirmBill">{{ __('factures.bill_client') }}</x-ui.button>
                    @if ($avanceId = $this->contrats->where('date_fin', '>=', today()->startOfMonth())->sortByDesc('date_debut')->first()?->id)
                        <x-ui.button variant="secondary" icon="calendar-days" wire:click="confirmAvance({{ $avanceId }})" loading="confirmAvance">{{ __('factures.avance.button') }}</x-ui.button>
                    @endif
                @endif
                @if ($canEdit)
                    <x-ui.button variant="secondary" icon="pencil-square" wire:click="editClient">{{ __('clients.edit') }}</x-ui.button>
                @endif
                @if ($canDelete || $canQuote)
                    <x-ui.dropdown width="w-56">
                        <x-slot:trigger>
                            <x-ui.button variant="secondary" size="icon" icon="ellipsis-horizontal" :aria-label="__('ui.actions')" />
                        </x-slot:trigger>
                        @if ($canQuote)
                            <x-ui.dropdown-item icon="clipboard-document-list" :href="route('devis.index', ['nouveau' => $client->id])">{{ __('devis.new') }}</x-ui.dropdown-item>
                        @endif
                        @if ($canDelete)
                            <x-ui.dropdown-item icon="trash" tone="danger" wire:click="confirmDelete">{{ __('clients.delete') }}</x-ui.dropdown-item>
                        @endif
                    </x-ui.dropdown>
                @endif
            </div>
        @endif
    </header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            {{-- Contrat en cours --}}
            <x-ui.card :title="__('contrats.current')" :description="$courant ? __('contrats.period', ['du' => \App\Support\Fmt::date($courant->date_debut), 'au' => \App\Support\Fmt::date($courant->date_fin)]) : null">
                @if ($courant)
                    <x-slot:actions>
                        @include('livewire.contrats.partials.documents-menu', ['contrat' => $courant])
                        @can('update', $courant)
                            <x-ui.button variant="ghost" size="sm" icon="pencil-square" wire:click="editContrat({{ $courant->id }})">{{ __('ui.edit') }}</x-ui.button>
                        @endcan
                        @can('resilier', $courant)
                            @if ($courant->resiliationDemandee())
                                <x-ui.button variant="ghost" size="sm" icon="x-circle" wire:click="confirmRefus({{ $courant->id }})">{{ __('resiliations.refuse') }}</x-ui.button>
                                <x-ui.button variant="accent" size="sm" icon="arrow-right-start-on-rectangle" wire:click="confirmResilier({{ $courant->id }})">{{ __('resiliations.validate') }}</x-ui.button>
                            @else
                                <x-ui.button variant="ghost" size="sm" icon="arrow-right-start-on-rectangle" wire:click="confirmResilier({{ $courant->id }})">{{ __('resiliations.action') }}</x-ui.button>
                            @endif
                        @endcan
                        @can('renew', $courant)
                            <x-ui.button :variant="in_array($etat, [\App\Enums\EtatContrat::BientotExpire, \App\Enums\EtatContrat::Expire], true) ? 'primary' : 'soft'" size="sm" icon="arrow-path" wire:click="confirmRenew({{ $courant->id }})">
                                {{ __('contrats.renew') }}@if ($courant->formule->majoration > 0) (+{{ $courant->formule->majorationLabel() }})@endif
                            </x-ui.button>
                        @endcan
                    </x-slot:actions>
                    <dl class="grid gap-x-6 gap-y-5 sm:grid-cols-2 xl:grid-cols-4">
                        <div>
                            <dt class="text-xs font-medium tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('contrats.fields.formule_id') }}</dt>
                            <dd class="mt-1 font-semibold">{{ $courant->formule->nom }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('contrats.monthly_ht') }}</dt>
                            <dd class="mt-1 font-semibold tabular">@money($courant->prixMensuelEffectif())
                                @if ($courant->aUnPrixNegocie())<x-ui.badge color="info" class="ml-1">{{ __('contrats.negotiated') }}</x-ui.badge>@endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('contrats.fields.bureau_id') }}</dt>
                            <dd class="mt-1 font-semibold">{{ $courant->bureau->intitule ?? __('contrats.no_bureau') }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('contrats.state') }}</dt>
                            <dd class="mt-1 flex flex-wrap gap-1.5"><x-ui.badge :color="$etat->color()" dot>{{ $courant->etatLabel() }}</x-ui.badge>@include('livewire.contrats.partials.signature-badge', ['contrat' => $courant])</dd>
                        </div>
                    </dl>
                    @if ($courant->resiliationDemandee())
                        <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-100">
                            <x-ui.badge color="warning" dot>{{ __('resiliations.badge_requested') }}</x-ui.badge>
                            <span class="ml-1">{{ __('resiliations.requested_text', ['date' => \App\Support\Fmt::date($courant->resiliation_souhaitee), 'demande' => \App\Support\Fmt::date($courant->resiliation_demandee_le)]) }}</span>
                            @if ($courant->resiliation_motif)<span class="mt-1 block text-xs italic">{{ __('resiliations.requested_motif', ['motif' => $courant->resiliation_motif]) }}</span>@endif
                        </p>
                    @elseif ($courant->statut === \App\Enums\StatutContrat::Resilie)
                        <p class="mt-4 text-sm text-ink-muted dark:text-slate-400">{{ __('resiliations.ended_on', ['date' => \App\Support\Fmt::date($courant->resilie_le), 'sortie' => \App\Support\Fmt::date($courant->date_fin)]) }}@if ($courant->resiliation_motif) — « {{ $courant->resiliation_motif }} »@endif</p>
                    @endif
                @else
                    <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('contrats.none') }}</p>
                @endif
            </x-ui.card>

            {{-- Avenants --}}
            @can('viewAny', \App\Models\Avenant::class)
                <livewire:contrats.contrat-avenants :client-id="$client->id" :key="'avenants-'.$client->id" />
            @endcan

            {{-- Historique --}}
            @if ($this->contrats->count() > 1)
                <x-ui.card :title="__('contrats.history')" :description="__('contrats.history_hint')" :padding="false">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-slate-50/80 text-left text-xs font-semibold tracking-wide text-ink-muted uppercase dark:bg-white/3 dark:text-slate-400">
                                <tr>
                                    <x-ui.th>{{ __('contrats.period_label') }}</x-ui.th>
                                    <x-ui.th>{{ __('contrats.fields.formule_id') }}</x-ui.th>
                                    <x-ui.th>{{ __('contrats.fields.bureau_id') }}</x-ui.th>
                                    <x-ui.th align="right">{{ __('contrats.monthly_ht') }}</x-ui.th>
                                    <x-ui.th>{{ __('contrats.state') }}</x-ui.th>
                                    <x-ui.th><span class="sr-only">{{ __('actes.documents') }}</span></x-ui.th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-white/6">
                                @foreach ($this->contrats as $h)
                                    <tr wire:key="hist-{{ $h->id }}">
                                        <x-ui.td class="whitespace-nowrap">{{ \App\Support\Fmt::date($h->date_debut) }} → {{ \App\Support\Fmt::date($h->date_fin) }}</x-ui.td>
                                        <x-ui.td>{{ $h->formule->nom }}</x-ui.td>
                                        <x-ui.td>{{ $h->bureau->intitule ?? '—' }}</x-ui.td>
                                        <x-ui.td align="right" class="whitespace-nowrap tabular">@money($h->prixMensuelEffectif())</x-ui.td>
                                        <x-ui.td><x-ui.badge :color="$h->etat()->color()">{{ $h->etatLabel() }}</x-ui.badge></x-ui.td>
                                        <x-ui.td align="right">@include('livewire.contrats.partials.documents-menu', ['contrat' => $h, 'compact' => true])</x-ui.td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-ui.card>
            @endif

            {{-- Factures --}}
            @if ($canSeeFactures)
                @php $situation = $this->situation; @endphp
                <x-ui.card :title="__('factures.title')" :description="$situation['ouvertes'] ? __('clients.billing_rest', ['reste' => $situation['reste']->format()]) : __('clients.billing_ok')" :padding="false">
                    @if ($situation['retard'])
                        <x-slot:actions>
                            <x-ui.badge color="danger" icon="exclamation-triangle">{{ trans_choice('clients.billing_late', $situation['retard'], ['count' => $situation['retard']]) }}</x-ui.badge>
                        </x-slot:actions>
                    @endif
                    @if ($this->factures->isEmpty())
                        <p class="p-5 text-sm text-ink-muted dark:text-slate-400">{{ __('clients.billing_none') }}</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <tbody class="divide-y divide-slate-100 dark:divide-white/6">
                                    @foreach ($this->factures as $f)
                                        <tr wire:key="cf-{{ $f->id }}" class="hover:bg-slate-50/70 dark:hover:bg-white/2">
                                            <td class="px-5 py-3 whitespace-nowrap">
                                                <a href="{{ route('factures.show', $f) }}" wire:navigate class="font-mono font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ $f->numero }}</a>@if ($f->estMemoire()) <x-ui.badge color="info">{{ __('factures.memoire.short') }}</x-ui.badge>@endif
                                                <p class="text-xs text-ink-muted dark:text-slate-400">@date($f->date)</p>
                                            </td>
                                            <td class="px-3 py-3 text-ink-muted dark:text-slate-400">{{ $f->devis ? __('factures.from_quote', ['numero' => $f->devis->numero]) : __('factures.subscription_month', ['mois' => $f->moisLabel()]) }}</td>
                                            <td class="px-3 py-3 text-right whitespace-nowrap tabular">@money($f->net)</td>
                                            <td class="px-5 py-3 text-right whitespace-nowrap"><x-ui.badge :color="$f->statutColor()" dot>{{ $f->statutLabel() }}</x-ui.badge></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <a href="{{ route('factures.index', ['q' => $client->compte_comptable]) }}" wire:navigate class="block border-t border-slate-100 px-5 py-2.5 text-center text-sm font-medium text-primary-700 hover:bg-slate-50 dark:border-white/6 dark:text-primary-300 dark:hover:bg-white/3">{{ __('clients.billing_all') }}</a>
                    @endif
                </x-ui.card>
            @endif

            {{-- Réservations --}}
            <x-ui.card :title="__('bureaux.reservations')" :padding="false">
                @if ($this->occupations->isEmpty())
                    <p class="p-5 text-sm text-ink-muted dark:text-slate-400">{{ __('bureaux.no_reservation_client') }}</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/6">
                        @foreach ($this->occupations as $o)
                            @php $enCours = $o->couvre(today()); @endphp
                            <li wire:key="occ-{{ $o->id }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                                <div class="flex items-center gap-3">
                                    <span class="flex size-9 items-center justify-center rounded-xl {{ $enCours ? 'bg-amber-50 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300' : 'bg-slate-100 text-slate-500 dark:bg-white/5 dark:text-slate-400' }}">
                                        <x-heroicon-o-building-office-2 class="size-5" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <p class="font-semibold">{{ $o->bureau->intitule }}</p>
                                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('contrats.period', ['du' => \App\Support\Fmt::date($o->du), 'au' => \App\Support\Fmt::date($o->au)]) }}</p>
                                    </div>
                                </div>
                                <div class="flex gap-1.5">
                                    @if ($o->isContrat())<x-ui.badge color="primary">{{ __('bureaux.tag_contract') }}</x-ui.badge>@endif
                                    @if ($enCours)
                                        <x-ui.badge color="warning" dot>{{ __('bureaux.status.en_cours') }}</x-ui.badge>
                                    @elseif ($o->du->isFuture())
                                        <x-ui.badge color="info">{{ __('bureaux.status.a_venir') }}</x-ui.badge>
                                    @else
                                        <x-ui.badge>{{ __('bureaux.status.terminee') }}</x-ui.badge>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>

        <div class="min-w-0 space-y-6">
            {{-- Dossier de domiciliation --}}
            @unless ($client->passager)
                <livewire:dossiers.dossier-client :client="$client" :key="'dossier-'.$client->id" />
            @endunless

            {{-- Avis de courrier et numérisation --}}
            @can(\App\Enums\Permission::CourrierVoir->value)
                <livewire:courrier.preferences-avis :client="$client" :key="'avis-'.$client->id" />
            @endcan

            {{-- Dépôt de garantie --}}
            <livewire:clients.depot-garantie :client="$client" :key="'depot-'.$client->id" />

            {{-- Coordonnées --}}
            <x-ui.card :title="__('clients.section_identity')">
                <dl class="space-y-3.5 text-sm">
                    @foreach ([
                        ['user', 'contact', $client->contact],
                        ['identification', 'identifiant_fiscal', $client->identifiant_fiscal],
                        ['map-pin', 'adresse', $client->adresse],
                        ['phone', 'telephone', $client->telephone],
                        ['envelope', 'email', $client->email],
                    ] as [$icon, $field, $value])
                        <div class="flex gap-3">
                            <x-dynamic-component :component="'heroicon-o-'.$icon" class="mt-0.5 size-4.5 shrink-0 text-slate-400" aria-hidden="true" />
                            <div class="min-w-0">
                                <dt class="text-xs text-ink-muted dark:text-slate-400">{{ __('clients.labels.'.$field) }}</dt>
                                <dd class="break-words font-medium">
                                    @if (blank($value))
                                        <span class="font-normal text-ink-muted dark:text-slate-500">—</span>
                                    @elseif ($field === 'email')
                                        <a href="mailto:{{ $value }}" class="text-primary-700 hover:underline dark:text-primary-300">{{ $value }}</a>
                                    @elseif ($field === 'telephone')
                                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $value) }}" class="hover:underline">{{ $value }}</a>
                                    @else
                                        {{ $value }}
                                    @endif
                                </dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
                @if ($client->notes)
                    <div class="mt-4 rounded-xl bg-amber-50/70 p-3 text-sm text-amber-950 dark:bg-amber-400/10 dark:text-amber-100">
                        <p class="mb-1 text-xs font-semibold">{{ __('clients.labels.notes') }}</p>
                        <p class="whitespace-pre-line">{{ $client->notes }}</p>
                    </div>
                @endif
            </x-ui.card>

            {{-- Accès au portail client --}}
            @if ($canInvite)
                <x-ui.card :title="__('portal.invite.title')">
                    @if ($compte)
                        <div class="flex items-start gap-3">
                            <span @class(['mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-full', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300' => $compte->is_active && $compte->email_verified_at, 'bg-amber-50 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300' => $compte->is_active && ! $compte->email_verified_at, 'bg-slate-100 text-slate-500 dark:bg-white/8' => ! $compte->is_active])>
                                <x-heroicon-o-user-circle class="size-5" aria-hidden="true" />
                            </span>
                            <div class="min-w-0 text-sm">
                                <p class="font-medium">{{ ! $compte->is_active ? __('portal.invite.state_suspended') : ($compte->email_verified_at ? __('portal.invite.state_active') : __('portal.invite.state_pending')) }}</p>
                                <p class="truncate text-ink-muted dark:text-slate-400">{{ $compte->email }}</p>
                                @if ($compte->last_login_at)<p class="text-xs text-ink-muted dark:text-slate-400">{{ __('portal.invite.last_login', ['date' => \App\Support\Fmt::dateTime($compte->last_login_at)]) }}</p>@endif
                            </div>
                        </div>
                        <div class="mt-4 flex flex-wrap gap-2">
                            @if (! $compte->email_verified_at)
                                <x-ui.button variant="soft" size="sm" icon="paper-airplane" wire:click="inviterPortail" loading="inviterPortail">{{ __('portal.invite.resend') }}</x-ui.button>
                            @endif
                            <x-ui.button variant="ghost" size="sm" :icon="$compte->is_active ? 'pause-circle' : 'play-circle'" wire:click="suspendrePortail">{{ $compte->is_active ? __('portal.invite.suspend') : __('portal.invite.reactivate') }}</x-ui.button>
                        </div>
                    @else
                        <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('portal.invite.text') }}</p>
                        <x-ui.button variant="soft" size="sm" icon="paper-airplane" class="mt-4" wire:click="inviterPortail" loading="inviterPortail" :disabled="blank($client->email)">{{ __('portal.invite.send') }}</x-ui.button>
                        @if (blank($client->email))<p class="mt-2 text-xs text-amber-700 dark:text-amber-300">{{ __('portal.invite.no_email') }}</p>@endif
                    @endif
                </x-ui.card>
            @endif

            {{-- Courrier --}}
            <x-ui.card :title="__('courrier.title')" :padding="false">
                @if ($canManageCourrier && $this->courriersARemettre > 1)
                    <x-slot:actions>
                        <x-ui.button variant="soft" size="sm" icon="check" wire:click="remettreTout">{{ __('courrier.hand_over_all') }}</x-ui.button>
                    </x-slot:actions>
                @endif
                @if ($this->courriers->isEmpty())
                    <p class="p-5 text-sm text-ink-muted dark:text-slate-400">{{ __('courrier.none_client') }}</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-white/6">
                        @foreach ($this->courriers as $m)
                            <li wire:key="mail-{{ $m->id }}" class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                                <div class="flex min-w-0 items-center gap-3">
                                    <x-dynamic-component :component="'heroicon-o-'.$m->type->icon()" class="size-5 shrink-0 {{ $m->estARemettre() ? 'text-amber-600 dark:text-amber-300' : 'text-slate-400' }}" aria-hidden="true" />
                                    <div class="min-w-0">
                                        <p class="truncate font-medium">{{ $m->type->label() }}@if ($m->expediteur) <span class="font-normal text-ink-muted dark:text-slate-400">· {{ $m->expediteur }}</span>@endif</p>
                                        <p class="text-xs text-ink-muted dark:text-slate-400">{{ __('courrier.received_on', ['date' => \App\Support\Fmt::date($m->recu_le)]) }}</p>
                                    </div>
                                </div>
                                @if ($m->estARemettre() && $canManageCourrier)
                                    <x-ui.button variant="soft" size="xs" icon="check" wire:click="remettre({{ $m->id }})">{{ __('courrier.hand_over') }}</x-ui.button>
                                @else
                                    <x-ui.badge :color="$m->statut->color()">{{ $m->statut->label() }}</x-ui.badge>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @can('viewAny', \App\Models\Courrier::class)
                        <a href="{{ route('courrier.index', ['q' => $client->raison_sociale, 'statut' => 'tous']) }}" class="block border-t border-slate-100 px-5 py-2.5 text-center text-sm font-medium text-primary-700 hover:bg-slate-50 dark:border-white/6 dark:text-primary-300 dark:hover:bg-white/3">{{ __('courrier.see_all') }}</a>
                    @endcan
                @endif
            </x-ui.card>
        </div>
    </div>

    {{-- Tiroir : fiche client --}}
    @if ($canEdit)
        <x-ui.drawer wire:model="showEditDrawer" :title="__('clients.edit_title')" width="max-w-xl">
            <form id="client-edit-form" wire:submit="saveClient">
                @include('livewire.clients.partials.client-fields', ['creating' => false])
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="client-edit-form" icon="check" loading="saveClient">{{ __('ui.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endif

    {{-- Tiroir : contrat --}}
    @if ($courant && auth()->user()->can('update', $courant))
        <x-ui.drawer wire:model="showContratDrawer" :title="__('contrats.edit_title')" :description="__('contrats.edit_hint')" width="max-w-xl">
            <form id="contrat-form" wire:submit="saveContrat">
                @if ($prixEfface)
                    <div class="mb-5 flex gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-100" role="status">
                        <x-heroicon-o-exclamation-triangle class="size-5 shrink-0" aria-hidden="true" />{{ __('contrats.price_cleared') }}
                    </div>
                @endif
                @include('livewire.clients.partials.contrat-fields', ['formules' => $this->formules, 'bureauxLibres' => $this->bureauxLibres, 'contrat' => $contrat])
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="contrat-form" icon="check" loading="saveContrat">{{ __('ui.save') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.drawer>
    @endif

    @include('livewire.contrats.partials.renew-modal')
    @include('livewire.contrats.partials.resiliation-modal')
    @if ($canBill)
        @include('livewire.factures.partials.avance-modal')
    @endif
    @include('livewire.contrats.partials.signature-modal')

    {{-- Facturer ce client --}}
    @if ($canBill && $this->aFacturer)
        @php $af = $this->aFacturer; @endphp
        <x-ui.modal wire:model="showBillModal" :title="__('factures.bill_client_title', ['client' => $client->raison_sociale, 'mois' => today()->translatedFormat('F Y')])" icon="document-currency-euro">
            <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('factures.bill_client_text', ['montant' => $af->prixMensuelEffectif()->format(), 'formule' => $af->formule->nom]) }}</p>
            @php $t = \App\Support\Totaux::calculer([$af->prixMensuelEffectif()]); @endphp
            <dl class="mt-3 space-y-1 rounded-xl bg-slate-50 p-3 text-sm tabular dark:bg-white/3">
                <div class="flex justify-between"><dt>{{ __('factures.doc.total_ttc') }}</dt><dd>{{ $t->ttc()->format() }}</dd></div>
                <div class="flex justify-between"><dt>{{ __('factures.doc.timbre') }}</dt><dd>{{ $t->timbre->format() }}</dd></div>
                <div class="flex justify-between font-semibold"><dt>{{ __('factures.doc.net') }}</dt><dd>{{ $t->net()->format() }}</dd></div>
            </dl>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="document-check" wire:click="bill" loading="bill">{{ trans_choice('factures.bill_n', 1, ['count' => 1]) }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    {{-- Suppression --}}
    @if ($canDelete)
        <x-ui.modal wire:model="showDeleteModal" :title="__('clients.delete_title', ['nom' => $client->raison_sociale])" icon="trash" tone="danger">
            @if ($client->canBeDeleted())
                @php $impact = $this->deleteImpact; @endphp
                <p class="text-sm text-ink-muted dark:text-slate-300">{{ __('clients.delete_text') }}</p>
                <ul class="mt-3 list-inside list-disc text-sm text-ink-muted dark:text-slate-300">
                    <li>{{ trans_choice('clients.delete_contracts', $impact['contrats'], ['count' => $impact['contrats']]) }}</li>
                    <li>{{ trans_choice('clients.delete_mail', $impact['courriers'], ['count' => $impact['courriers']]) }}</li>
                    <li>{{ trans_choice('clients.delete_reservations', $impact['occupations'], ['count' => $impact['occupations']]) }}</li>
                </ul>
            @else
                <p class="text-sm text-red-700 dark:text-red-300">{{ trans_choice('clients.errors.has_documents', $client->documentsComptablesCount(), ['count' => $client->documentsComptablesCount()]) }}</p>
            @endif
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ $client->canBeDeleted() ? __('ui.cancel') : __('ui.close') }}</x-ui.button>
                @if ($client->canBeDeleted())
                    <x-ui.button variant="danger" icon="trash" wire:click="delete" loading="delete">{{ __('clients.delete_confirm') }}</x-ui.button>
                @endif
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
