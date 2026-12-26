@php
    $b = $d['bureaux']; $s = $d['salles']; $c = $d['commercial']; $k = $c['periode'];
    $pct = fn ($v) => $v === null ? '—' : str_replace('.', ',', (string) $v).' %';
@endphp
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-direction.kpi :label="__('direction.activite.bureaux')" :value="$b['nombre'] ? $pct(end($b['taux'])) : '—'" :hint="__('direction.activite.occupes', ['occupes' => $b['occupes'], 'nombre' => $b['nombre'], 'date' => $p->au->format('d/m/Y')])" />
    <x-direction.kpi :label="__('direction.activite.par_bureau')" :value="$b['par_bureau']->format()" :hint="__('direction.activite.loyers', ['montant' => $b['loyers']->format()])" />
    <x-direction.kpi :label="__('direction.activite.salles')" :value="$pct($s['taux'])" :hint="trans_choice('direction.activite.demi_journees', $s['demi_journees'], ['count' => $s['demi_journees']]).' · '.$p->vueLabel()" />
    <x-direction.kpi :label="__('direction.activite.conversion')" :value="$pct($k['taux'])" :hint="__('direction.activite.conversion_hint', ['gagnes' => $k['gagnes'], 'perdus' => $k['perdus'], 'total' => $k['total']]).($k['delai_jours'] !== null ? ' · '.trans_choice('direction.activite.delai', $k['delai_jours'], ['count' => $k['delai_jours']]) : '')" />
</div>
<div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
    <x-ui.card :title="__('direction.activite.occupation')" :description="__('direction.activite.occupation_hint')">
        <x-ui.chart type="area" unit="percent" :height="260" :label="__('direction.activite.occupation')" :categories="$b['categories']" :series="[['name' => __('direction.excel.occupation'), 'data' => $b['taux']]]" :colors="['serie1']" />
    </x-ui.card>
    <x-ui.card :title="__('direction.activite.prospects')" :description="__('direction.activite.prospects_hint')">
        <x-ui.chart type="bar" :height="260" :label="__('direction.activite.prospects')" :categories="$c['categories']" :colors="['serie1', 'serie2']"
            :series="[['name' => __('direction.excel.recus'), 'data' => $c['recus']], ['name' => __('direction.excel.gagnes'), 'data' => $c['gagnes']]]" />
    </x-ui.card>
</div>
<x-ui.table>
    <x-slot:head><x-ui.th>{{ __('direction.excel.bureau') }}</x-ui.th><x-ui.th>{{ __('direction.excel.occupant') }}</x-ui.th><x-ui.th align="right">{{ __('direction.excel.loyer') }}</x-ui.th><x-ui.th>{{ __('direction.excel.jusquau') }}</x-ui.th></x-slot:head>
    @forelse ($b['bureaux'] as $l)
        <tr>
            <x-ui.td class="font-medium">{{ $l['intitule'] }}</x-ui.td>
            <x-ui.td>@if ($l['occupant']){{ $l['occupant'] }}@else<x-ui.badge color="success">{{ __('direction.activite.vide') }}</x-ui.badge>@endif</x-ui.td>
            <x-ui.td align="right">{{ $l['loyer']?->format() ?? '—' }}</x-ui.td>
            <x-ui.td>{{ $l['jusquau']?->format('d/m/Y') ?? '—' }}</x-ui.td>
        </tr>
    @empty
        <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-ink-muted dark:text-slate-400">{{ __('direction.activite.aucun_bureau') }}</td></tr>
    @endforelse
</x-ui.table>
<div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
    <x-ui.table>
        <x-slot:head><x-ui.th>{{ __('direction.excel.salle') }}</x-ui.th><x-ui.th align="right">{{ __('direction.excel.demi_journees') }}</x-ui.th><x-ui.th align="right">{{ __('direction.excel.occupation') }}</x-ui.th><x-ui.th align="right">{{ __('direction.excel.ca_ht') }}</x-ui.th></x-slot:head>
        @foreach ($s['salles'] as $l)
            <tr><x-ui.td class="font-medium">{{ $l['nom'] }}</x-ui.td><x-ui.td align="right">{{ $l['demi_journees'] }}</x-ui.td><x-ui.td align="right">{{ $pct($l['taux']) }}</x-ui.td><x-ui.td align="right">{{ $l['montant']->format(false) }}</x-ui.td></tr>
        @endforeach
    </x-ui.table>
    <x-ui.table>
        <x-slot:head><x-ui.th>{{ __('direction.excel.source') }}</x-ui.th>@foreach (['recus', 'gagnes', 'perdus', 'conversion'] as $t)<x-ui.th align="right">{{ __('direction.excel.'.$t) }}</x-ui.th>@endforeach</x-slot:head>
        @foreach ($k['sources'] as $l)
            <tr><x-ui.td class="font-medium">{{ __('prospects.sources.'.$l['source']) }}</x-ui.td><x-ui.td align="right">{{ $l['total'] }}</x-ui.td><x-ui.td align="right">{{ $l['gagnes'] }}</x-ui.td><x-ui.td align="right">{{ $l['perdus'] }}</x-ui.td><x-ui.td align="right">{{ $pct($l['taux']) }}</x-ui.td></tr>
        @endforeach
    </x-ui.table>
</div>
