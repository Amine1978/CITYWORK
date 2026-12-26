@php $parMode = $this->parMode; $max = max(1, $parMode->max(fn ($l) => $l['montant']->millimes)); @endphp
<div>
    <x-ui.page-header :title="__('tresorerie.journal.title')" :description="__('tresorerie.journal.description')" icon="banknotes">
        @if ($canExport)
            <x-slot:actions>
                <x-ui.button variant="secondary" icon="arrow-down-tray" wire:click="export" loading="export">{{ __('tresorerie.journal.export') }}</x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    {{-- Période --}}
    <div class="card mb-6 flex flex-wrap items-end gap-4 p-4">
        <x-ui.field :label="__('tresorerie.from')" for="journal-du" class="w-full sm:w-44">
            <x-ui.input id="journal-du" type="date" wire:model.live="du" />
        </x-ui.field>
        <x-ui.field :label="__('tresorerie.to')" for="journal-au" class="w-full sm:w-44">
            <x-ui.input id="journal-au" type="date" wire:model.live="au" />
        </x-ui.field>
        <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('tresorerie.shortcuts') }}">
            @foreach (['aujourdhui', 'mois', 'mois_precedent', 'annee'] as $r)
                <x-ui.button variant="ghost" size="sm" wire:click="periode('{{ $r }}')">{{ __('tresorerie.periods.'.$r) }}</x-ui.button>
            @endforeach
        </div>
        <p class="text-sm text-ink-muted sm:ml-auto dark:text-slate-400">
            {{ __('tresorerie.journal.period', ['du' => \App\Support\Fmt::date($periodeDu), 'au' => \App\Support\Fmt::date($periodeAu)]) }}
        </p>
    </div>

    @if ($voitDepenses)
        <div class="mb-6 flex gap-1 overflow-x-auto rounded-xl bg-slate-100 p-1 sm:inline-flex dark:bg-white/5" role="tablist" aria-label="{{ __('tresorerie.journal.title') }}">
            @foreach (['reglements' => 'arrow-down-left', 'sorties' => 'arrow-up-right', 'caisse' => 'banknotes'] as $cle => $icone)
                <button type="button" role="tab" aria-selected="{{ $onglet === $cle ? 'true' : 'false' }}" wire:click="$set('vue', '{{ $cle }}')"
                    @class(['inline-flex flex-1 items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold whitespace-nowrap transition duration-150 sm:flex-none',
                        'bg-white text-ink shadow-sm dark:bg-white/10 dark:text-white' => $onglet === $cle,
                        'text-ink-muted hover:text-ink dark:text-slate-400 dark:hover:text-white' => $onglet !== $cle])>
                    <x-dynamic-component :component="'heroicon-o-'.$icone" class="size-4.5" aria-hidden="true" />{{ __('tresorerie.journal.views.'.$cle) }}
                </button>
            @endforeach
        </div>
    @endif

    @if ($onglet !== 'reglements')
        <div wire:key="journal-{{ $onglet }}">@include('livewire.tresorerie.partials.'.$onglet)</div>
    @else
    <div class="grid gap-6 xl:grid-cols-3">
        {{-- Totaux par mode --}}
        <div class="min-w-0 xl:col-span-1">
            <x-ui.card :title="__('tresorerie.journal.by_mode')" :description="trans_choice('tresorerie.journal.count', $total['nombre'], ['count' => $total['nombre']])" class="xl:sticky xl:top-20">
                <p class="text-xs font-semibold tracking-wide text-ink-muted uppercase dark:text-slate-400">{{ __('tresorerie.journal.total') }}</p>
                <p class="font-display tabular mt-1 text-3xl font-bold text-ink dark:text-white">{{ $total['montant']->format() }}</p>

                <ul class="mt-6 space-y-4">
                    @foreach ($parMode as $l)
                        <li wire:key="mode-{{ $l['mode']->value }}">
                            <button type="button" wire:click="$set('mode', '{{ $mode === $l['mode']->value ? '' : $l['mode']->value }}')"
                                @class(['group w-full rounded-lg text-left transition duration-150 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary-600', 'opacity-50' => $l['nombre'] === 0])
                                aria-pressed="{{ $mode === $l['mode']->value ? 'true' : 'false' }}">
                                <span class="flex items-center justify-between gap-3 text-sm">
                                    <span class="inline-flex items-center gap-2 font-medium text-ink group-hover:text-primary-700 dark:text-slate-100 dark:group-hover:text-primary-300">
                                        <x-dynamic-component :component="'heroicon-o-'.$l['mode']->icon()" class="size-4.5 text-slate-400" aria-hidden="true" />
                                        {{ $l['mode']->label() }}
                                        <span class="text-xs font-normal text-ink-muted dark:text-slate-400">({{ $l['nombre'] }})</span>
                                    </span>
                                    <span class="tabular font-semibold text-ink dark:text-white">{{ $l['montant']->format() }}</span>
                                </span>
                                <span class="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-white/8" aria-hidden="true">
                                    <span @class(['block h-full rounded-full transition-all duration-200', 'bg-primary-500' => $mode === '' || $mode === $l['mode']->value, 'bg-slate-300 dark:bg-white/20' => $mode !== '' && $mode !== $l['mode']->value])
                                        style="width: {{ round($l['montant']->millimes * 100 / $max, 1) }}%"></span>
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
                @if ($mode !== '')
                    <x-ui.button variant="ghost" size="sm" icon="x-mark" class="mt-5" wire:click="$set('mode', '')">{{ __('tresorerie.journal.all_modes') }}</x-ui.button>
                @endif
            </x-ui.card>
        </div>

        {{-- Détail --}}
        <div class="min-w-0 xl:col-span-2">
            <x-ui.table :paginator="$this->reglements">
                <x-slot:toolbar>
                    <div class="w-full sm:w-64">
                        <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('tresorerie.journal.search')" :aria-label="__('ui.search')" />
                    </div>
                    <div class="w-full sm:w-48">
                        <x-ui.select wire:model.live="mode" :aria-label="__('tresorerie.columns.mode')">
                            <option value="">{{ __('tresorerie.journal.all_modes') }}</option>
                            @foreach ($modes as $m)
                                <option value="{{ $m->value }}">{{ $m->label() }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <x-ui.th>{{ __('tresorerie.columns.date') }}</x-ui.th>
                    <x-ui.th>{{ __('tresorerie.columns.mode') }}</x-ui.th>
                    <x-ui.th>{{ __('tresorerie.columns.facture_client') }}</x-ui.th>
                    <x-ui.th align="right">{{ __('tresorerie.columns.montant') }}</x-ui.th>
                </x-slot:head>

                @forelse ($this->reglements as $r)
                    <tr wire:key="reglement-{{ $r->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                        <x-ui.td class="whitespace-nowrap tabular">@date($r->date)</x-ui.td>
                        <x-ui.td class="whitespace-nowrap">
                            <span class="inline-flex items-center gap-1.5"><x-dynamic-component :component="'heroicon-o-'.$r->mode->icon()" class="size-4.5 text-slate-400" aria-hidden="true" />{{ $r->mode->label() }}</span>
                            @if ($r->referenceComplete())
                                <p class="mt-0.5 max-w-56 truncate text-xs text-ink-muted dark:text-slate-400" title="{{ $r->referenceComplete() }}">{{ $r->referenceComplete() }}</p>
                            @endif
                            @if ($r->estEffet())
                                <p class="mt-0.5 text-xs">
                                    @if ($r->rapproche_le)
                                        <span class="text-emerald-700 dark:text-emerald-300">{{ __('tresorerie.cashed_on_short', ['date' => \App\Support\Fmt::date($r->rapproche_le)]) }}</span>
                                    @else
                                        <span class="text-amber-700 dark:text-amber-300">{{ __('tresorerie.to_cash') }}</span>
                                    @endif
                                </p>
                            @endif
                        </x-ui.td>
                        <x-ui.td class="min-w-48">
                            <a href="{{ route('factures.show', $r->facture_id) }}" class="font-mono text-sm font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $r->facture->numero }}</a>
                            <p class="text-xs text-ink-muted dark:text-slate-400">{{ $r->facture->client->raison_sociale }} · {{ $r->facture->client->compte_comptable }}</p>
                            @if ($r->source === 'releve')<x-ui.badge color="info" class="mt-1">{{ __('tresorerie.sources.releve') }}</x-ui.badge>@endif
                        </x-ui.td>
                        <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">{{ $r->montant->format() }}</x-ui.td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">
                            <x-ui.empty-state :title="__('tresorerie.journal.empty_title')" :description="__('tresorerie.journal.empty_text')" :illustration="$search !== '' ? 'search' : 'invoice'" />
                        </td>
                    </tr>
                @endforelse
            </x-ui.table>
        </div>
    </div>
    @endif
</div>
