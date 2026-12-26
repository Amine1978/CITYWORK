@php
    $d = $demande;
    $retard = $d->enRetard();
@endphp
<div>
    <a href="{{ route('demandes.index') }}" wire:navigate class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-muted hover:text-primary-700 dark:text-slate-400 dark:hover:text-primary-300">
        <x-heroicon-m-arrow-left class="size-4" aria-hidden="true" />{{ __('demandes.back') }}
    </a>

    <x-ui.page-header :title="$d->titre" :description="$d->reference().' · '.$d->categorie->nom" icon="wrench-screwdriver">
        <x-slot:actions>
            <x-ui.badge :color="\App\Models\Demande::prioriteColor($d->priorite)">{{ __('demandes.priorites.'.$d->priorite) }}</x-ui.badge>
            <x-ui.badge :color="$retard ? 'danger' : $d->statutColor()" dot>{{ $retard ? __('demandes.retard') : $d->statutLabel() }}</x-ui.badge>
            @if ($d->estOuverte())
                <x-ui.button icon="check-circle" wire:click="ouvrirResolution">{{ __('demandes.resoudre.button') }}</x-ui.button>
            @endif
            @if ($d->statut !== 'fermee')
                <x-ui.button variant="secondary" icon="archive-box" wire:click="fermer" wire:confirm="{{ __('demandes.fermer_confirm') }}">{{ __('demandes.fermer') }}</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if ($d->statut === 'resolue' || $d->statut === 'fermee')
        <p class="mb-4 flex flex-wrap items-center gap-2 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:bg-emerald-400/10 dark:text-emerald-100">
            <x-heroicon-o-check-badge class="size-5 shrink-0" aria-hidden="true" />
            <span>
                {{ $d->resolue_le ? __('demandes.resolue_le', ['date' => $d->resolue_le->setTimezone('Africa/Tunis')->format('d/m/Y H:i')]) : '' }}
                @if ($d->fermee_le) · {{ __('demandes.fermee_le', ['date' => $d->fermee_le->setTimezone('Africa/Tunis')->format('d/m/Y H:i')]) }}@endif
                @if ($d->note) · <strong>{{ __('demandes.note_client', ['note' => $d->note]) }}</strong> {{ str_repeat('★', $d->note) }}@if ($d->commentaire_note) — « {{ $d->commentaire_note }} »@endif @endif
            </span>
        </p>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-6 xl:col-span-1">
            <x-ui.card>
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-ink-muted dark:text-slate-400">{{ __('demandes.fields.client_id') }}</dt>
                        <dd class="text-right font-medium"><a href="{{ route('clients.show', $d->client_id) }}" wire:navigate class="text-primary-700 underline dark:text-primary-300">{{ $d->client->raison_sociale }}</a>
                            @if ($d->client->telephone)<br><a href="tel:{{ preg_replace('/[^0-9+]/', '', $d->client->telephone) }}" class="text-xs text-ink-muted dark:text-slate-400">{{ $d->client->telephone }}</a>@endif</dd>
                    </div>
                    @if ($d->lieu)
                        <div class="flex justify-between gap-4"><dt class="text-ink-muted dark:text-slate-400">{{ __('demandes.fields.lieu') }}</dt><dd class="text-right font-medium">{{ $d->lieu }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-4"><dt class="text-ink-muted dark:text-slate-400">{{ __('demandes.fields.origine') }}</dt><dd class="text-right font-medium">{{ __('demandes.origine.'.$d->origine) }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-ink-muted dark:text-slate-400">{{ __('demandes.fields.created_at') }}</dt><dd class="text-right font-medium tabular">{{ $d->created_at->setTimezone('Africa/Tunis')->format('d/m/Y H:i') }}</dd></div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-ink-muted dark:text-slate-400">{{ __('demandes.fields.echeance') }}</dt>
                        <dd @class(['text-right font-medium tabular', 'text-red-700 dark:text-red-300' => $retard])>{{ $d->echeance->setTimezone('Africa/Tunis')->format('d/m/Y H:i') }}
                            @if ($d->estOuverte())<br><span class="text-xs font-normal">{{ $retard ? __('demandes.retard_depuis', ['duree' => $d->echeance->diffForHumans(null, true, true)]) : __('demandes.reste', ['duree' => $d->echeance->diffForHumans(null, true, true)]) }}</span>@endif</dd>
                    </div>
                </dl>
            </x-ui.card>

            @if ($d->estOuverte())
                <x-ui.card :title="__('demandes.fields.assignee_id')">
                    <form wire:submit="prendreEnCharge" class="flex items-end gap-2">
                        <x-ui.field :label="__('demandes.attribuer')" for="assignee" error="assigneeId" class="min-w-0 flex-1">
                            <x-ui.select id="assignee" wire:model="assigneeId">
                                <option value="">{{ __('demandes.sans_assignee') }}</option>
                                @foreach ($this->equipe as $u)
                                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>
                        <x-ui.button type="submit" variant="secondary" icon="hand-raised" loading="prendreEnCharge">{{ $d->statut === 'nouvelle' ? __('demandes.prendre') : __('demandes.attribuer') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @else
                <x-ui.card>
                    <p class="text-sm"><span class="text-ink-muted dark:text-slate-400">{{ __('demandes.fields.assignee_id') }} :</span> <strong>{{ $d->assignee?->name ?? __('demandes.sans_assignee') }}</strong></p>
                </x-ui.card>
            @endif

            @if ($d->consommation)
                <p class="flex items-start gap-2 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-100">
                    <x-heroicon-o-banknotes class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
                    <span>{{ __('demandes.facturation.facturee', ['designation' => $d->consommation->designation, 'quantite' => $d->consommation->quantite, 'montant' => $d->consommation->montant()->format()]) }}
                        @if ($canServices)<br><a href="{{ route('services.index') }}" wire:navigate class="font-semibold underline">{{ __('demandes.facturation.lien') }}</a>@endif</span>
                </p>
            @endif
        </div>

        <div class="min-w-0 space-y-6 xl:col-span-2">
            <x-ui.card :title="__('demandes.fil')">
                <ol class="space-y-4">
                    <li class="rounded-xl bg-slate-50 p-4 dark:bg-white/5">
                        <p class="mb-1 text-xs font-semibold text-ink-muted dark:text-slate-400">{{ $d->client->raison_sociale }} · {{ $d->created_at->setTimezone('Africa/Tunis')->format('d/m/Y H:i') }}</p>
                        <p class="text-sm whitespace-pre-line">{{ $d->description }}</p>
                    </li>
                    @foreach ($d->messages as $m)
                        <li wire:key="msg-{{ $m->id }}" @class([
                            'rounded-xl p-4',
                            'bg-slate-50 dark:bg-white/5' => $m->du_client,
                            'ml-6 bg-amber-50 ring-1 ring-amber-200 dark:bg-amber-400/10 dark:ring-amber-400/20' => $m->interne,
                            'ml-6 bg-primary-50 dark:bg-primary-400/10' => ! $m->du_client && ! $m->interne,
                        ])>
                            <p class="mb-1 flex flex-wrap items-center gap-2 text-xs font-semibold text-ink-muted dark:text-slate-400">
                                {{ $m->du_client ? $d->client->raison_sociale : ($m->auteur?->name ?? '—') }} · {{ $m->created_at->setTimezone('Africa/Tunis')->format('d/m/Y H:i') }}
                                @if ($m->interne)<x-ui.badge color="warning" icon="lock-closed">{{ __('demandes.interne') }}</x-ui.badge>@endif
                            </p>
                            <p class="text-sm whitespace-pre-line">{{ $m->contenu }}</p>
                        </li>
                    @endforeach
                </ol>

                @if ($d->statut !== 'fermee')
                    <form wire:submit="repondre" class="mt-6 space-y-3 border-t border-slate-100 pt-5 dark:border-white/5">
                        <x-ui.field :label="__('demandes.repondre.label')" for="reponse" error="reponse">
                            <x-ui.textarea id="reponse" wire:model="reponse" rows="4" maxlength="5000" :placeholder="__('demandes.repondre.placeholder')" />
                        </x-ui.field>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex flex-wrap gap-4">
                                <x-ui.checkbox id="interne" wire:model.live="interne" :label="__('demandes.repondre.interne')" />
                                @if (! $interne && $d->estOuverte())
                                    <x-ui.checkbox id="attente" wire:model="attenteClient" :label="__('demandes.repondre.attente')" />
                                @endif
                            </div>
                            <x-ui.button type="submit" :icon="$interne ? 'lock-closed' : 'paper-airplane'" loading="repondre">{{ __('demandes.repondre.envoyer') }}</x-ui.button>
                        </div>
                    </form>
                @endif
            </x-ui.card>
        </div>
    </div>

    <x-ui.modal wire:model="showResoudre" :title="__('demandes.resoudre.title')" icon="check-circle" width="max-w-lg">
        <form id="resoudre-form" wire:submit="resoudre" class="space-y-4">
            <x-ui.field :label="__('demandes.resoudre.message')" for="msg-resolution" error="messageResolution" required>
                <x-ui.textarea id="msg-resolution" wire:model="messageResolution" rows="4" maxlength="5000" />
            </x-ui.field>
            @if ($canFacturer)
                <x-ui.checkbox id="facturer" wire:model.live="facturer" :label="__('demandes.resoudre.facturer')" :description="__('demandes.resoudre.facturer_hint')" />
                @if ($facturer)
                    @php $choisi = $services->firstWhere('id', (int) $serviceId); @endphp
                    <div class="grid gap-3 sm:grid-cols-5">
                        <x-ui.field :label="__('demandes.resoudre.service')" for="res-service" error="serviceId" class="sm:col-span-3" required>
                            <x-ui.select id="res-service" wire:model.live="serviceId">
                                <option value="">—</option>
                                @foreach ($services as $s)
                                    <option value="{{ $s->id }}">{{ $s->nom }} ({{ $s->prix_unitaire->format() }}/{{ $s->unite }})</option>
                                @endforeach
                            </x-ui.select>
                        </x-ui.field>
                        <x-ui.field :label="__('demandes.resoudre.quantite')" for="res-qte" error="quantite" class="sm:col-span-2" required>
                            <x-ui.input id="res-qte" type="number" min="1" max="999" wire:model="quantite" />
                        </x-ui.field>
                    </div>
                    <x-ui.field :label="__('demandes.resoudre.prix')" for="res-prix" error="prix" :hint="$choisi ? __('demandes.resoudre.prix_hint', ['prix' => $choisi->prix_unitaire->format()]) : null">
                        <x-ui.input id="res-prix" wire:model="prix" inputmode="decimal" suffix="TND" :placeholder="$choisi?->prix_unitaire->toInput()" />
                    </x-ui.field>
                @endif
            @endif
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="resoudre-form" icon="check" loading="resoudre">{{ __('demandes.resoudre.button') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
