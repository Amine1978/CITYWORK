@php $imp = $d['impayes']; $prev = $d['previsions']; $voitClients = auth()->user()->can(\App\Enums\Permission::ClientsVoir->value); @endphp
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-direction.kpi :label="__('direction.kpi.impayes', ['date' => $p->au->format('d/m/Y')])" :value="$imp['total']->format()" :hint="trans_choice('direction.tresorerie.pieces', $imp['nombre'], ['count' => $imp['nombre']])" />
    <x-direction.kpi :label="__('direction.tresorerie.retard')" :value="$imp['retard']->format()" :tone="$imp['nombre_retard'] > 0 ? 'danger' : null" :hint="trans_choice('direction.tresorerie.pieces', $imp['nombre_retard'], ['count' => $imp['nombre_retard']])" />
    <x-direction.kpi :label="__('direction.tresorerie.delai')" :value="$d['delai'] === null ? '—' : trans_choice('direction.tresorerie.jours', $d['delai'], ['count' => $d['delai']])"
        :hint="$d['delai_n1'] !== null ? __('direction.tresorerie.delai_n1', ['jours' => $d['delai_n1']]) : __('direction.tresorerie.delai_hint')" />
    <x-direction.kpi :label="__('direction.tresorerie.attendu')" :value="$prev['total']->format()" :hint="__('direction.tresorerie.attendu_hint')" />
</div>
<div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
    <x-ui.card :title="__('direction.tresorerie.anciennete')" :description="__('direction.excel.situation', ['date' => $p->au->format('d/m/Y')])">
        <x-direction.parts :lignes="array_map(fn ($t) => ['libelle' => $t['libelle'].' ('.$t['nombre'].')'] + $t, $imp['tranches'])" />
    </x-ui.card>
    <x-ui.card :title="__('direction.tresorerie.debiteurs')" :padding="false">
        @if ($imp['clients'] === [])
            <x-ui.empty-state :title="__('direction.tresorerie.aucun')" illustration="invoice" class="py-8" />
        @else
            <ul class="divide-y divide-slate-100 dark:divide-white/6">
                @foreach ($imp['clients'] as $c)
                    <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                        @if ($voitClients)<a href="{{ route('clients.show', $c['id']) }}" wire:navigate class="min-w-0 truncate font-medium text-ink hover:text-primary-700 dark:text-slate-200 dark:hover:text-primary-300">{{ $c['nom'] }}</a>@else<span class="min-w-0 truncate font-medium text-ink dark:text-slate-200">{{ $c['nom'] }}</span>@endif
                        <span class="flex shrink-0 items-center gap-2">
                            @if ($c['jours'] > 0)<x-ui.badge color="danger">{{ __('direction.tresorerie.retard_jours', ['jours' => $c['jours']]) }}</x-ui.badge>@endif
                            <span class="font-semibold text-ink tabular dark:text-white">{{ $c['reste']->format() }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</div>
<x-ui.card :title="__('direction.tresorerie.previsions')" :description="__('direction.tresorerie.previsions_hint', ['date' => $p->aujourdhui->format('d/m/Y')])">
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-ui.chart type="bar" unit="money" stacked :height="280" :label="__('direction.tresorerie.previsions')" :categories="array_column($prev['mois'], 'libelle')" :colors="['serie1', 'serie2', 'serie3']"
            :series="array_map(fn ($c) => ['name' => __('direction.excel.'.$c), 'data' => array_map(fn ($l) => $l[$c]->millimes / 1000, $prev['mois'])], ['factures', 'abonnements', 'effets'])" />
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="text-xs text-ink-muted dark:text-slate-400"><tr><th scope="col" class="py-2 text-left font-semibold">{{ __('direction.month') }}</th>@foreach (['factures', 'abonnements', 'effets', 'total'] as $c)<th scope="col" class="py-2 pl-3 text-right font-semibold">{{ __('direction.excel.'.$c) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/6">
                    @foreach ($prev['mois'] as $l)
                        <tr><th scope="row" class="py-2.5 text-left font-medium text-ink dark:text-slate-200">{{ $l['libelle'] }}</th>@foreach (['factures', 'abonnements', 'effets', 'total'] as $c)<td class="py-2.5 pl-3 text-right whitespace-nowrap tabular {{ $c === 'total' ? 'font-semibold text-ink dark:text-white' : 'text-ink dark:text-slate-300' }}">{{ $l[$c]->format(false) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
            <p class="mt-3 text-xs text-ink-muted dark:text-slate-400">{{ __('direction.excel.note_previsions', ['retard' => $prev['retard']->format()]) }}</p>
        </div>
    </div>
</x-ui.card>
