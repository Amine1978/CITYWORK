@php
    $mvt = $d['mouvements'];
    $f = $d['fidelite'];
    $pct = fn (?float $v) => $v === null ? '—' : str_replace('.', ',', (string) $v).' %';
    $mm = fn (int $v) => \App\Support\Money::ofMillimes($v)->format(false);
@endphp
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-direction.kpi :label="__('direction.kpi.recurrent')" :value="$d['revenu']->format()" :hint="trans_choice('direction.kpi.clients', $d['clients'], ['count' => $d['clients']]).' · '.__('direction.recurrent.moyenne', ['montant' => $d['moyenne']->format()])" />
    <x-direction.kpi :label="__('direction.recurrent.renouvellement')" :value="$pct($f['taux'])"
        :hint="$f['termines'] > 0 ? __('direction.recurrent.renouvellement_hint', ['renouveles' => $f['renouveles'], 'termines' => $f['termines'], 'resilies' => $f['resilies'], 'expires' => $f['expires']]) : __('direction.recurrent.renouvellement_none')" />
    <x-direction.kpi :label="__('direction.recurrent.depart')" :value="$pct($f['taux_depart'])" :hint="__('direction.recurrent.depart_hint', ['partis' => $f['partis'], 'debut' => $f['clients_debut']])" />
    <x-direction.kpi :label="__('direction.recurrent.a_renouveler')" :value="$d['a_renouveler']['revenu']->format()" :hint="trans_choice('direction.recurrent.a_renouveler_hint', $d['a_renouveler']['nombre'], ['count' => $d['a_renouveler']['nombre']])" />
</div>
<div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
    <x-ui.card :title="__('direction.recurrent.title')" :description="__('direction.recurrent.hint')">
        <x-ui.chart type="area" unit="money" :height="280" :label="__('direction.recurrent.title')" :categories="array_column($mvt, 'libelle')"
            :series="[['name' => __('direction.kpi.recurrent'), 'data' => array_map(fn ($l) => $l['revenu'] / 1000, $mvt)]]" :colors="['serie1']" />
    </x-ui.card>
    <x-ui.card :title="__('direction.recurrent.mouvements')" :description="__('direction.recurrent.mouvements_hint')">
        <x-ui.chart type="bar" unit="money" stacked :height="280" :label="__('direction.recurrent.mouvements')" :categories="array_column($mvt, 'libelle')" :colors="['serie1', 'perte']"
            :series="[
                ['name' => __('direction.recurrent.gains'), 'data' => array_map(fn ($l) => ($l['nouveaux'] + $l['hausses']) / 1000, $mvt)],
                ['name' => __('direction.recurrent.pertes'), 'data' => array_map(fn ($l) => -($l['baisses'] + $l['departs']) / 1000, $mvt)],
            ]" />
    </x-ui.card>
</div>
<x-ui.table>
    <x-slot:head>
        <x-ui.th>{{ __('direction.month') }}</x-ui.th>
        @foreach (['revenu', 'nb_clients', 'mvt_nouveaux', 'hausses', 'baisses', 'departs'] as $c)<x-ui.th align="right">{{ __('direction.excel.'.$c) }}</x-ui.th>@endforeach
    </x-slot:head>
    @foreach (array_reverse($mvt) as $l)
        <tr wire:key="mvt-{{ $l['cle'] }}">
            <x-ui.td class="font-medium">{{ $l['libelle'] }}</x-ui.td>
            <x-ui.td align="right" class="font-semibold">{{ $mm($l['revenu']) }}</x-ui.td>
            <x-ui.td align="right">{{ $l['clients'] }}</x-ui.td>
            <x-ui.td align="right">{{ $l['nouveaux'] ? '+'.$mm($l['nouveaux']).' ('.$l['nb_nouveaux'].')' : '—' }}</x-ui.td>
            <x-ui.td align="right">{{ $l['hausses'] ? '+'.$mm($l['hausses']) : '—' }}</x-ui.td>
            <x-ui.td align="right">{{ $l['baisses'] ? $mm(-$l['baisses']) : '—' }}</x-ui.td>
            <x-ui.td align="right">{{ $l['departs'] ? $mm(-$l['departs']).' ('.$l['nb_departs'].')' : '—' }}</x-ui.td>
        </tr>
    @endforeach
</x-ui.table>
