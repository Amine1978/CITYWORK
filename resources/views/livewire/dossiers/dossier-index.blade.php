<div>
    <x-ui.page-header :title="__('dossiers.title')" :description="__('dossiers.description')" icon="folder-open" />

    <div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([['a_valider', 'inbox-arrow-down', 'night'], ['incomplets', 'exclamation-triangle', 'danger'], ['a_renouveler', 'clock', 'amber'], ['complets', 'check-badge', 'primary']] as [$key, $icon, $tone])
            <button type="button" wire:click="$set('vue', '{{ $key }}')" aria-pressed="{{ $vue === $key ? 'true' : 'false' }}"
                @class(['card flex items-center gap-3 p-4 text-left transition duration-150 hover:-translate-y-0.5 hover:shadow-[var(--shadow-lift)]', 'ring-2 ring-primary-500 dark:ring-primary-400' => $vue === $key])>
                <span @class([
                    'flex size-10 shrink-0 items-center justify-center rounded-xl',
                    'bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300' => $tone === 'primary',
                    'bg-amber-50 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300' => $tone === 'amber',
                    'bg-red-50 text-red-700 dark:bg-red-400/10 dark:text-red-300' => $tone === 'danger',
                    'bg-night-50 text-night-700 dark:bg-night-400/15 dark:text-night-200' => $tone === 'night',
                ])><x-dynamic-component :component="'heroicon-o-'.$icon" class="size-5" aria-hidden="true" /></span>
                <span>
                    <span class="block font-display text-2xl leading-none font-bold tabular">{{ $this->compteurs[$key] }}</span>
                    <span class="mt-1 block text-xs text-ink-muted dark:text-slate-400">{{ __('dossiers.list.views.'.$key) }}</span>
                </span>
            </button>
        @endforeach
    </div>

    <x-ui.table :paginator="$page">
        <x-slot:toolbar>
            <div class="w-full sm:w-64">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('dossiers.list.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-56">
                <x-ui.select wire:model.live="vue" :aria-label="__('dossiers.list.state')">
                    @foreach (\App\Livewire\Dossiers\DossierIndex::VUES as $v)
                        <option value="{{ $v }}">{{ __('dossiers.list.views.'.$v) }}</option>
                    @endforeach
                </x-ui.select>
            </div>
        </x-slot:toolbar>
        <x-slot:head>
            <x-ui.th>{{ __('tresorerie.columns.client') }}</x-ui.th>
            <x-ui.th>{{ __('dossiers.list.pieces') }}</x-ui.th>
            <x-ui.th class="hidden md:table-cell">{{ __('dossiers.list.state') }}</x-ui.th>
            <x-ui.th align="right"><span class="sr-only">{{ __('ui.actions') }}</span></x-ui.th>
        </x-slot:head>
        @forelse ($page as $l)
            @php $c = $l['client']; $e = $l['etat']; $pct = $e['obligatoires'] > 0 ? (int) round($e['valides'] * 100 / $e['obligatoires']) : 100; @endphp
            <tr wire:key="dos-{{ $c->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td class="min-w-44">
                    <a href="{{ route('clients.show', $c->id) }}" class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $c->raison_sociale }}</a>
                    <p class="font-mono text-xs text-ink-muted dark:text-slate-400">{{ $c->compte_comptable }} · {{ __('clients.personnes.'.$c->personne) }}</p>
                </x-ui.td>
                <x-ui.td class="min-w-40">
                    <div class="flex items-center gap-2">
                        <div class="h-2 w-24 overflow-hidden rounded-full bg-slate-100 dark:bg-white/8"><div @class(['h-full rounded-full', 'bg-emerald-500' => $e['complet'], 'bg-amber-500' => ! $e['complet']]) style="width: {{ $pct }}%"></div></div>
                        <span class="text-xs tabular text-ink-muted dark:text-slate-400">{{ $e['valides'] }}/{{ $e['obligatoires'] }}</span>
                    </div>
                </x-ui.td>
                <x-ui.td class="hidden md:table-cell">
                    <div class="flex flex-wrap gap-1.5">
                        @if ($e['complet'])<x-ui.badge color="success" dot>{{ __('dossiers.complete') }}</x-ui.badge>@endif
                        @if ($e['attente'])<x-ui.badge color="info">{{ __('dossiers.list.to_validate', ['count' => $e['attente']]) }}</x-ui.badge>@endif
                        @if ($e['manquantes'])<x-ui.badge color="neutral">{{ __('dossiers.list.missing', ['count' => $e['manquantes']]) }}</x-ui.badge>@endif
                        @if ($e['expirees'])<x-ui.badge color="danger">{{ __('dossiers.list.expired', ['count' => $e['expirees']]) }}</x-ui.badge>@endif
                        @if ($e['bientot'])<x-ui.badge color="warning">{{ __('dossiers.list.soon', ['count' => $e['bientot']]) }}</x-ui.badge>@endif
                    </div>
                </x-ui.td>
                <x-ui.td align="right">
                    <x-ui.button variant="ghost" size="sm" icon="folder-open" :href="route('clients.show', $c->id)" wire:navigate>{{ __('ui.view') }}</x-ui.button>
                </x-ui.td>
            </tr>
        @empty
            <tr><td colspan="4"><x-ui.empty-state :title="__('dossiers.list.empty')" :illustration="$search !== '' ? 'search' : 'invoice'" /></td></tr>
        @endforelse
    </x-ui.table>
</div>
