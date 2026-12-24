@php $ind = $this->indicateurs; @endphp
<div>
    <x-ui.page-header :title="__('depots.list.title')" :description="__('depots.list.description')" icon="shield-check" />

    <div class="mb-6 grid gap-3 sm:grid-cols-3">
        <x-ui.stat :label="__('depots.list.kpi_held')" :value="$ind['detenu']->format()" icon="shield-check" tone="night" />
        <x-ui.stat :label="__('depots.list.kpi_to_cash')" :value="$ind['a_encaisser']->format()" icon="banknotes" :tone="$ind['a_encaisser']->isPositive() ? 'amber' : 'success'" />
        <x-ui.stat :label="__('depots.list.kpi_to_return')" :value="(string) $ind['a_restituer']" icon="arrow-uturn-left" :tone="$ind['a_restituer'] > 0 ? 'amber' : 'success'" />
    </div>

    <x-ui.table :paginator="$this->depots">
        <x-slot:toolbar>
            <div class="w-full sm:w-64">
                <x-ui.input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('depots.list.search')" :aria-label="__('ui.search')" />
            </div>
            <div class="w-full sm:w-52">
                <x-ui.select wire:model.live="etat" :aria-label="__('tresorerie.effects.state')">
                    @foreach (\App\Livewire\Tresorerie\DepotsIndex::ETATS as $e)
                        <option value="{{ $e }}">{{ __('depots.list.states.'.$e) }}</option>
                    @endforeach
                </x-ui.select>
            </div>
        </x-slot:toolbar>

        <x-slot:head>
            <x-ui.th>{{ __('tresorerie.columns.client') }}</x-ui.th>
            <x-ui.th class="hidden md:table-cell">{{ __('depots.list.contrat_fin') }}</x-ui.th>
            <x-ui.th align="right">{{ __('depots.requested') }}</x-ui.th>
            <x-ui.th align="right" class="hidden sm:table-cell">{{ __('depots.cashed') }}</x-ui.th>
            <x-ui.th align="right">{{ __('depots.held') }}</x-ui.th>
            <x-ui.th>{{ __('tresorerie.effects.state') }}</x-ui.th>
        </x-slot:head>

        @forelse ($this->depots as $d)
            @php $detenu = \App\Support\Money::ofMillimes((int) $d->encaisse_sum - (int) $d->sorti_sum); @endphp
            <tr wire:key="dg-{{ $d->id }}" class="transition-colors duration-150 hover:bg-slate-50/70 dark:hover:bg-white/2">
                <x-ui.td class="min-w-40">
                    <a href="{{ route('clients.show', $d->client_id) }}" class="font-semibold hover:text-primary-700 dark:hover:text-primary-300">{{ $d->client->raison_sociale }}</a>
                    <p class="font-mono text-xs text-ink-muted dark:text-slate-400">{{ $d->client->compte_comptable }}</p>
                </x-ui.td>
                <x-ui.td class="hidden whitespace-nowrap tabular md:table-cell">@if ($d->contrat)@date($d->contrat->date_fin)@else — @endif</x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular">{{ $d->montant->format() }}</x-ui.td>
                <x-ui.td align="right" class="hidden whitespace-nowrap tabular sm:table-cell">{{ \App\Support\Money::ofMillimes((int) $d->encaisse_sum)->format() }}</x-ui.td>
                <x-ui.td align="right" class="whitespace-nowrap tabular font-semibold">{{ $detenu->format() }}</x-ui.td>
                <x-ui.td class="whitespace-nowrap">
                    <x-ui.badge :color="match ($d->statut) { 'solde' => 'neutral', 'encaisse' => 'success', default => 'warning' }" dot>{{ __('depots.statuts.'.$d->statut) }}</x-ui.badge>
                    @if ($d->estSolde() && $d->solde_le)
                        <a href="{{ route('depots.recu', $d) }}" target="_blank" class="ml-2 text-xs font-medium text-primary-700 hover:underline dark:text-primary-300">{{ __('depots.receipt') }}</a>
                    @endif
                </x-ui.td>
            </tr>
        @empty
            <tr>
                <td colspan="6">
                    <x-ui.empty-state :title="__('depots.list.empty')" :illustration="$search !== '' ? 'search' : 'invoice'" />
                </td>
            </tr>
        @endforelse
    </x-ui.table>
</div>
