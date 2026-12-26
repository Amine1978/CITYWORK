@php
    $dinars = fn (?\App\Support\Money $m) => $m === null ? null : $m->millimes / 1000;
    $suivi = $d['suivi'];
    $aObjectif = collect($suivi)->contains(fn ($l) => $l['objectif'] !== null);
    $proj = $d['projection'];
    $series = [
        ['name' => (string) $p->mois->year, 'type' => 'column', 'data' => array_map(fn ($l) => $l['passe'] ? $dinars($l['ca']) : null, $suivi)],
        ['name' => (string) ($p->mois->year - 1), 'type' => 'column', 'data' => array_map(fn ($l) => $dinars($l['ca_n1']), $suivi)],
    ];
    if ($aObjectif) {
        $series[] = ['name' => __('direction.objectif'), 'type' => 'line', 'data' => array_map(fn ($l) => $dinars($l['objectif']), $suivi)];
    }
@endphp
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
    <x-direction.kpi :label="__('direction.kpi.mois', ['mois' => mb_strtolower($p->moisLabel())])" :value="$d['mois']['montant']->format()" :evolution="$d['mois']['evolution']"
        :reference="$d['mois']['evolution'] !== null ? __('direction.kpi.n1', ['montant' => $d['mois']['n1']->format()]) : __('direction.kpi.no_n1')" />
    <x-direction.kpi :label="__('direction.kpi.annee', ['annee' => $p->mois->year])" :value="$d['annee']['montant']->format()" :evolution="$d['annee']['evolution']"
        :reference="$d['annee']['evolution'] !== null ? __('direction.kpi.n1', ['montant' => $d['annee']['n1']->format()]) : __('direction.kpi.no_n1')" />
    <x-direction.kpi :label="__('direction.kpi.recurrent')" :value="$d['recurrent']['revenu']->format()" :evolution="$d['recurrent']['evolution']"
        :reference="__('direction.kpi.vs_mois')" :hint="trans_choice('direction.kpi.clients', $d['recurrent']['clients'], ['count' => $d['recurrent']['clients']])" />
    <x-direction.kpi :label="__('direction.kpi.encaisse')" :value="$d['encaisse']->format()" :hint="__('direction.kpi.encaisse_hint')" />
    <x-direction.kpi :label="__('direction.kpi.impayes', ['date' => $p->au->format('d/m/Y')])" :value="$d['impayes']['total']->format()"
        :hint="$d['impayes']['nombre_retard'] > 0 ? __('direction.kpi.retard', ['montant' => $d['impayes']['retard']->format()]) : __('direction.kpi.no_retard')" />
    <x-direction.kpi :label="__('direction.kpi.memoires')" :value="$d['memoires']['montant']->format()" :hint="trans_choice('direction.kpi.memoires_hint', $d['memoires']['nombre'], ['count' => $d['memoires']['nombre']])" />
</div>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-[1fr_360px]">
    <x-ui.card :title="__('direction.ca.title', ['annee' => $p->mois->year])" :description="__('direction.ca.hint')">
        <x-ui.chart type="mixte" unit="money" :height="320" :label="__('direction.ca.title', ['annee' => $p->mois->year])"
            :categories="array_column($suivi, 'libelle')" :series="$series" :colors="['serie1', 'repere', 'objectif']" />
    </x-ui.card>
    <x-ui.card :title="__('direction.objectifs.progress')">
        @php $fixe = $d['mois']['objectif'] || $d['annee']['objectif'] || $d['objectif_occupation'] !== null || $d['objectif_nouveaux'] !== null; @endphp
        <div class="space-y-5">
            @if ($d['mois']['objectif'])
                <x-direction.objectif :label="__('direction.kpi.mois', ['mois' => mb_strtolower($p->moisLabel())])" :valeur="$d['mois']['montant']->millimes" :cible="$d['mois']['objectif']->millimes"
                    :texte="__('direction.objectifs.of', ['realise' => $d['mois']['montant']->format(), 'objectif' => $d['mois']['objectif']->format()])" />
            @endif
            @if ($d['annee']['objectif'])
                <x-direction.objectif :label="__('direction.objectifs.cumul')" :valeur="$d['annee']['montant']->millimes" :cible="$d['annee']['objectif']->millimes"
                    :texte="__('direction.objectifs.of', ['realise' => $d['annee']['montant']->format(), 'objectif' => $d['annee']['objectif']->format()])" />
            @endif
            @if ($d['objectif_occupation'] !== null)
                <x-direction.objectif :label="__('direction.objectifs.occupation_label')" :valeur="$d['occupation']" :cible="$d['objectif_occupation']"
                    :texte="__('direction.objectifs.of', ['realise' => str_replace('.', ',', (string) $d['occupation']).' %', 'objectif' => $d['objectif_occupation'].' %'])" />
            @endif
            @if ($d['objectif_nouveaux'] !== null)
                <x-direction.objectif :label="__('direction.objectifs.nouveaux')" :valeur="$d['nouveaux']" :cible="$d['objectif_nouveaux']"
                    :texte="__('direction.objectifs.of', ['realise' => $d['nouveaux'], 'objectif' => $d['objectif_nouveaux']])" />
            @endif
            @unless ($fixe)
                <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('direction.objectifs.none') }}</p>
            @endunless
            <div class="border-t border-slate-100 pt-4 dark:border-white/8">
                <p class="text-sm font-medium text-ink-muted dark:text-slate-400">{{ __('direction.projection.title', ['annee' => $p->mois->year]) }}</p>
                <p class="mt-1 font-display text-xl font-bold text-ink dark:text-white">{{ $proj['projection']->format() }}</p>
                @if ($proj['objectif'])<p class="text-xs text-ink-muted dark:text-slate-400">{{ __('direction.projection.goal', ['montant' => $proj['objectif']->format()]) }}</p>@endif
                <p class="mt-2 text-xs text-ink-muted dark:text-slate-400">{{ __('direction.projection.hint', ['recurrent' => $proj['recurrent']->format(), 'autres' => $proj['autres']->format()]) }}</p>
            </div>
        </div>
    </x-ui.card>
</div>

<x-ui.table>
    <x-slot:head>
        <x-ui.th>{{ __('direction.month') }}</x-ui.th>
        <x-ui.th align="right">{{ __('direction.excel.ca_ht') }}</x-ui.th>
        <x-ui.th align="right">{{ __('direction.excel.ca_n1') }}</x-ui.th>
        <x-ui.th align="right">{{ __('direction.objectif') }}</x-ui.th>
        <x-ui.th align="right">{{ __('direction.excel.ecart') }}</x-ui.th>
        <x-ui.th align="right">{{ __('direction.excel.occupation') }}</x-ui.th>
        <x-ui.th align="right">{{ __('direction.objectifs.nouveaux') }}</x-ui.th>
    </x-slot:head>
    @foreach ($suivi as $l)
        <tr wire:key="suivi-{{ $l['cle'] }}">
            <x-ui.td class="font-medium">{{ $l['libelle'] }}</x-ui.td>
            <x-ui.td align="right">{{ $l['passe'] ? $l['ca']->format(false) : '—' }}</x-ui.td>
            <x-ui.td align="right">{{ $l['ca_n1']->format(false) }}</x-ui.td>
            <x-ui.td align="right">{{ $l['objectif']?->format(false) ?? '—' }}</x-ui.td>
            <x-ui.td align="right">@if ($l['ecart'])<span class="{{ $l['ecart']->isNegative() ? 'text-red-700 dark:text-red-300' : 'text-emerald-700 dark:text-emerald-300' }}">{{ ($l['ecart']->isPositive() ? '+' : '').$l['ecart']->format(false) }}</span>@else — @endif</x-ui.td>
            <x-ui.td align="right">{{ $l['occupation'] === null ? '—' : str_replace('.', ',', (string) $l['occupation']).' %' }}</x-ui.td>
            <x-ui.td align="right">{{ $l['nouveaux'] ?? '—' }}</x-ui.td>
        </tr>
    @endforeach
</x-ui.table>
