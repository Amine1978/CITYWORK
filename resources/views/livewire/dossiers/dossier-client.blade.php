{{-- Dossier de domiciliation d'un client (fiche client et portail). --}}
@php
    $e = $this->etat;
    $portail = $this->portail();
    $gerer = ! $portail && auth()->user()->can('create', \App\Models\DossierPiece::class);
    $route = $portail ? 'portal.dossier.piece' : 'dossiers.piece';
    $couleurs = ['manquante' => 'neutral', 'en_attente' => 'info', 'refusee' => 'danger', 'validee' => 'success', 'bientot' => 'warning', 'expiree' => 'danger'];
    $pct = $e['obligatoires'] > 0 ? (int) round($e['valides'] * 100 / $e['obligatoires']) : 100;
@endphp
<div>
    <x-ui.card :title="$portail ? null : __('dossiers.title')" :padding="false">
        @unless ($portail)
            <x-slot:actions>
                <x-ui.badge :color="$e['complet'] ? 'success' : ($this->concerne ? 'danger' : 'neutral')" dot>{{ $e['complet'] ? __('dossiers.complete') : __('dossiers.incomplete') }}</x-ui.badge>
            </x-slot:actions>
        @endunless
        <div class="px-5 pt-4">
            <div class="flex items-center justify-between gap-3 text-sm">
                <span class="text-ink-muted dark:text-slate-400">{{ __('dossiers.progress', ['valides' => $e['valides'], 'obligatoires' => $e['obligatoires']]) }}</span>
                <span class="font-semibold tabular">{{ $pct }} %</span>
            </div>
            <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-white/8" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('dossiers.title') }}">
                <div @class(['h-full rounded-full transition-all duration-200', 'bg-emerald-500' => $e['complet'], 'bg-amber-500' => ! $e['complet']]) style="width: {{ $pct }}%"></div>
            </div>
            @if (! $portail && ! $this->concerne)
                <p class="mt-2 text-xs text-ink-muted dark:text-slate-400">{{ __('dossiers.not_required') }}</p>
            @endif
        </div>

        <ul class="mt-3 divide-y divide-slate-100 dark:divide-white/6">
            @foreach ($e['lignes'] as $l)
                @php $p = $l['piece']; $a = $l['attente']; $r = $l['refusee']; @endphp
                <li wire:key="pt-{{ $l['type']->id }}" class="px-5 py-3.5">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold">{{ $l['type']->nom }}
                                @unless ($l['type']->obligatoire)<span class="ml-1 text-xs font-normal text-ink-muted dark:text-slate-400">({{ __('dossiers.optional') }})</span>@endunless
                            </p>
                            @if ($portail && $l['type']->description)<p class="text-xs text-ink-muted dark:text-slate-400">{{ $l['type']->description }}</p>@endif
                        </div>
                        <x-ui.badge :color="$couleurs[$l['statut']]" dot>{{ __('dossiers.statuts.'.$l['statut']) }}</x-ui.badge>
                    </div>

                    @if ($p)
                        <p class="mt-1 text-xs text-ink-muted dark:text-slate-400">
                            <a href="{{ route($route, $p) }}" target="_blank" class="font-medium text-primary-700 hover:underline dark:text-primary-300">{{ $p->nom_original }}</a>
                            · {{ $p->tailleLabel() }}
                            @if ($p->delivre_le) · {{ __('dossiers.issued_on', ['date' => \App\Support\Fmt::date($p->delivre_le)]) }}@endif
                            @if ($p->expire_le) · <span @class(['font-semibold text-red-700 dark:text-red-300' => $l['statut'] === 'expiree', 'font-semibold text-amber-700 dark:text-amber-300' => $l['statut'] === 'bientot'])>{{ __('dossiers.expires_on', ['date' => \App\Support\Fmt::date($p->expire_le)]) }}</span>@endif
                        </p>
                    @endif
                    @if ($a)
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-night-50/60 px-3 py-2 text-xs dark:bg-night-400/10">
                            <span>{{ __('dossiers.pending_new', ['date' => \App\Support\Fmt::date($a->created_at)]) }} ·
                                <a href="{{ route($route, $a) }}" target="_blank" class="font-medium text-primary-700 hover:underline dark:text-primary-300">{{ $a->nom_original }}</a></span>
                            <span class="flex gap-1">
                                @if ($gerer)
                                    <x-ui.button variant="soft" size="sm" icon="check" wire:click="openValider({{ $a->id }})">{{ __('dossiers.validate') }}</x-ui.button>
                                    <x-ui.button variant="ghost" size="sm" icon="x-mark" wire:click="openRefuser({{ $a->id }})">{{ __('dossiers.refuse') }}</x-ui.button>
                                @elseif ($portail && $a->par_client)
                                    <x-ui.button variant="ghost" size="sm" icon="trash" wire:click="supprimer({{ $a->id }})" wire:confirm="{{ __('dossiers.portal.cancel_pending') }} ?">{{ __('dossiers.portal.cancel_pending') }}</x-ui.button>
                                @endif
                            </span>
                        </div>
                    @elseif ($r && ! $p)
                        <p class="mt-1 text-xs text-red-700 dark:text-red-300">{{ __('dossiers.refused_reason', ['motif' => $r->motif_refus]) }}</p>
                    @endif

                    @if ($this->peutDeposer() && ! $a)
                        <div class="mt-2">
                            <x-ui.button :variant="in_array($l['statut'], ['manquante', 'refusee', 'expiree', 'bientot'], true) ? 'soft' : 'ghost'" size="sm" icon="arrow-up-tray" wire:click="openDeposer({{ $l['type']->id }})">
                                {{ $p ? __('dossiers.replace') : __('dossiers.deposit') }}
                            </x-ui.button>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>

        @if ($gerer)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-5 py-3 dark:border-white/6">
                <span class="text-xs text-ink-muted dark:text-slate-400">@if ($client->dossier_relance_le){{ __('dossiers.reminded_on', ['date' => \App\Support\Fmt::date($client->dossier_relance_le)]) }}@endif</span>
                @if ($client->email && (! $e['complet'] || $e['expirees'] + $e['bientot'] > 0))
                    <x-ui.button variant="ghost" size="sm" icon="envelope" wire:click="relancer" loading="relancer">{{ __('dossiers.remind') }}</x-ui.button>
                @endif
            </div>
        @endif
    </x-ui.card>

    {{-- Dépôt --}}
    <x-ui.modal wire:model="showDeposer" :title="__('dossiers.deposit')" icon="arrow-up-tray" width="max-w-lg">
        @php $typeChoisi = collect($e['lignes'])->first(fn ($l) => $l['type']->id === $typeId)['type'] ?? null; @endphp
        <x-ui.field :label="__('dossiers.type')" for="dp-type" error="typeId" required>
            <x-ui.select id="dp-type" wire:model.live="typeId">
                @foreach ($e['lignes'] as $l)
                    <option value="{{ $l['type']->id }}">{{ $l['type']->nom }}</option>
                @endforeach
            </x-ui.select>
        </x-ui.field>
        @if ($typeChoisi?->description)<p class="mt-1 text-xs text-ink-muted dark:text-slate-400">{{ $typeChoisi->description }}</p>@endif
        <x-ui.field class="mt-4" :label="__('dossiers.file', ['max' => intdiv((int) config('citywork.dossier.taille_max_ko'), 1024)])" for="dp-fichier" error="fichier" required>
            <input id="dp-fichier" type="file" wire:model="fichier" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"
                class="block w-full text-sm text-ink-muted file:mr-3 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-700 hover:file:bg-primary-100 dark:text-slate-300 dark:file:bg-primary-400/10 dark:file:text-primary-200" />
            <div wire:loading wire:target="fichier" class="mt-1 text-xs text-ink-muted">…</div>
        </x-ui.field>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <x-ui.field :label="__('dossiers.delivre_le')" for="dp-delivre" error="delivreLe">
                <x-ui.input id="dp-delivre" type="date" wire:model.live="delivreLe" max="{{ now()->toDateString() }}" />
            </x-ui.field>
            <x-ui.field :label="__('dossiers.expire_le')" for="dp-expire" error="expireLe">
                <x-ui.input id="dp-expire" type="date" wire:model="expireLe" />
            </x-ui.field>
        </div>
        <p class="mt-2 text-xs text-ink-muted dark:text-slate-400">{{ $typeChoisi?->validite_mois ? __('dossiers.expire_hint', ['mois' => $typeChoisi->validite_mois]) : __('dossiers.expire_hint_free') }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button icon="arrow-up-tray" wire:click="deposer" loading="deposer">{{ $portail ? __('dossiers.portal.send') : __('dossiers.deposit') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    @unless ($portail)
        <x-ui.modal wire:model="showValider" :title="__('dossiers.validate_title')" icon="check-badge">
            <x-ui.field :label="__('dossiers.expire_le')" for="dv-expire" error="expireLe" :hint="__('dossiers.expire_hint_free')">
                <x-ui.input id="dv-expire" type="date" wire:model="expireLe" />
            </x-ui.field>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button icon="check" wire:click="valider" loading="valider">{{ __('dossiers.validate') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
        <x-ui.modal wire:model="showRefuser" :title="__('dossiers.refuse_title')" icon="x-circle" tone="danger">
            <x-ui.field :label="__('dossiers.refuse_reason')" for="dr-motif" error="motif" required>
                <x-ui.textarea id="dr-motif" wire:model="motif" rows="3" maxlength="255" />
            </x-ui.field>
            <x-slot:footer>
                <x-ui.button variant="secondary" x-on:click="open = false">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button variant="danger" icon="x-circle" wire:click="refuser" loading="refuser">{{ __('dossiers.refuse') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endunless
</div>
