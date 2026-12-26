@php
    $pct = fn ($v) => $v === null ? '—' : str_replace('.', ',', (string) $v).' %';
    $mois = mb_strtolower($p->moisLabel());
    $n1 = fn (array $r) => $r['ca']->isZero() && $r['charges']->isZero() ? null : __('direction.resultat.n1', ['montant' => $r['resultat']->format()]);
    $ev = $d['evolution']; $prev = $d['previsions'];
    $budgets = collect($d['categories'])->contains(fn ($c) => $c['budget'] !== null);
@endphp
@if ($d['a_confirmer'] > 0)
    <p class="flex items-start gap-2 rounded-xl bg-amber-50 p-4 text-sm text-amber-800 dark:bg-amber-400/10 dark:text-amber-200"><x-heroicon-o-exclamation-triangle class="size-5 shrink-0" aria-hidden="true" />{{ trans_choice('direction.resultat.a_confirmer', $d['a_confirmer'], ['count' => $d['a_confirmer']]) }}</p>
@endif
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
    <x-direction.kpi :label="__('direction.resultat.du_mois', ['mois' => $mois])" :value="$d['mois']['resultat']->format()" :tone="$d['mois']['resultat']->isNegative() ? 'danger' : null" :hint="$n1($d['mois_n1'])" />
    <x-direction.kpi :label="__('direction.resultat.charges_mois', ['mois' => $mois])" :value="$d['mois']['charges']->format()" :hint="__('direction.resultat.sur_ca', ['montant' => $d['mois']['ca']->format()])" />
    <x-direction.kpi :label="__('direction.resultat.marge_mois')" :value="$pct($d['mois']['marge'])" :hint="__('direction.resultat.marge_hint')" />
    <x-direction.kpi :label="__('direction.resultat.de_annee', ['annee' => $p->mois->year])" :value="$d['annee']['resultat']->format()" :tone="$d['annee']['resultat']->isNegative() ? 'danger' : null" :hint="$n1($d['annee_n1'])" />
    <x-direction.kpi :label="__('direction.resultat.charges_annee', ['annee' => $p->mois->year])" :value="$d['annee']['charges']->format()" :hint="__('direction.resultat.sur_ca', ['montant' => $d['annee']['ca']->format()])" />
    <x-direction.kpi :label="__('direction.resultat.marge_annee')" :value="$pct($d['annee']['marge'])" :hint="__('direction.resultat.marge_hint')" />
</div>

<x-ui.card :title="__('direction.resultat.evolution', ['annee' => $p->mois->year])" :description="__('direction.resultat.note')">
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-ui.chart type="bar" unit="money" :height="300" :label="__('direction.resultat.evolution', ['annee' => $p->mois->year])" :categories="array_map(fn ($l) => \Carbon\CarbonImmutable::parse($l['cle'].'-01')->translatedFormat('M'), $ev)" :colors="['serie1', 'serie3']"
            :series="[['name' => __('direction.excel.ca_ht'), 'data' => array_map(fn ($l) => $l['ca']->millimes / 1000, $ev)], ['name' => __('direction.excel.charges'), 'data' => array_map(fn ($l) => $l['charges']->millimes / 1000, $ev)]]" />
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="text-xs text-ink-muted dark:text-slate-400"><tr><th scope="col" class="py-2 text-left font-semibold">{{ __('direction.month') }}</th>@foreach (['ca_ht', 'charges', 'resultat', 'marge'] as $c)<th scope="col" class="py-2 pl-3 text-right font-semibold">{{ __('direction.excel.'.$c) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/6">
                    @foreach ($ev as $l)
                        <tr class="tabular text-ink dark:text-slate-300"><th scope="row" class="py-2 text-left font-medium">{{ $l['libelle'] }}</th><td class="py-2 pl-3 text-right whitespace-nowrap">{{ $l['ca']->format(false) }}</td><td class="py-2 pl-3 text-right whitespace-nowrap">{{ $l['charges']->format(false) }}</td><td class="py-2 pl-3 text-right font-semibold whitespace-nowrap {{ $l['resultat']->isNegative() ? 'text-red-700 dark:text-red-300' : '' }}">{{ $l['resultat']->format(false) }}</td><td class="py-2 pl-3 text-right whitespace-nowrap">{{ $pct($l['marge']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-ui.card>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
    <x-ui.card :title="__('direction.resultat.categories')" :description="$p->vueLabel()">
        @if (collect($d['categories'])->contains(fn ($c) => $c['montant']->isPositive()))
            <x-direction.parts :lignes="array_values(array_filter($d['categories'], fn ($c) => $c['montant']->isPositive()))" />
        @else
            <x-ui.empty-state :title="__('direction.resultat.aucune')" illustration="invoice" class="py-8" />
        @endif
        @if ($d['investissements']->isPositive())<p class="mt-4 border-t border-slate-100 pt-3 text-sm text-ink-muted dark:border-white/8 dark:text-slate-400">{{ __('direction.resultat.investissements', ['montant' => $d['investissements']->format()]) }}</p>@endif
    </x-ui.card>
    <x-ui.card :title="__('direction.resultat.budgets')" :description="$p->vueLabel()">
        @if ($budgets)
            <div class="relative overflow-x-auto"><table class="min-w-full text-sm">
                <thead class="text-xs text-ink-muted dark:text-slate-400"><tr><th scope="col" class="py-2 text-left font-semibold">{{ __('direction.excel.categorie') }}</th>@foreach (['depense', 'budget', 'ecart'] as $c)<th scope="col" class="py-2 pl-3 text-right font-semibold">{{ __('direction.excel.'.$c) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/6">
                    @foreach ($d['categories'] as $c)
                        @continue ($c['budget'] === null)
                        <tr class="tabular text-ink dark:text-slate-300"><th scope="row" class="py-2 text-left font-medium">{{ $c['libelle'] }}</th><td class="py-2 pl-3 text-right whitespace-nowrap">{{ $c['montant']->format(false) }}</td><td class="py-2 pl-3 text-right whitespace-nowrap">{{ $c['budget']->format(false) }}</td><td class="py-2 pl-3 text-right font-semibold whitespace-nowrap {{ $c['depasse'] ? 'text-red-700 dark:text-red-300' : '' }}">{{ $c['ecart']->format(false) }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        @else
            <p class="text-sm text-ink-muted dark:text-slate-400">{{ __('direction.resultat.sans_budget') }}</p>
        @endif
    </x-ui.card>
</div>

<x-ui.card :title="__('direction.resultat.previsions')" :description="__('direction.tresorerie.previsions_hint', ['date' => $p->aujourdhui->format('d/m/Y')])">
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-ui.chart type="bar" unit="money" :height="280" :label="__('direction.resultat.previsions')" :categories="array_column($prev, 'libelle')" :colors="['serie1', 'serie3']"
            :series="[['name' => __('direction.excel.entrees'), 'data' => array_map(fn ($l) => $l['entrees']->millimes / 1000, $prev)], ['name' => __('direction.excel.sorties'), 'data' => array_map(fn ($l) => $l['total']->millimes / 1000, $prev)]]" />
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="text-xs text-ink-muted dark:text-slate-400"><tr><th scope="col" class="py-2 text-left font-semibold">{{ __('direction.month') }}</th>@foreach (['entrees', 'sorties', 'solde'] as $c)<th scope="col" class="py-2 pl-3 text-right font-semibold">{{ __('direction.excel.'.$c) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/6">
                    @foreach ($prev as $l)
                        <tr class="tabular text-ink dark:text-slate-300"><th scope="row" class="py-2.5 text-left font-medium">{{ $l['libelle'] }}</th><td class="py-2.5 pl-3 text-right whitespace-nowrap">{{ $l['entrees']->format(false) }}</td><td class="py-2.5 pl-3 text-right whitespace-nowrap">{{ $l['total']->format(false) }}</td><td class="py-2.5 pl-3 text-right font-semibold whitespace-nowrap {{ $l['solde']->isNegative() ? 'text-red-700 dark:text-red-300' : '' }}">{{ $l['solde']->format(false) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            <p class="mt-3 text-xs text-ink-muted dark:text-slate-400">{{ __('direction.resultat.note_previsions', ['entrees' => $d['retard_entrees']->format(), 'sorties' => $d['retard_sorties']->format()]) }}</p>
        </div>
    </div>
</x-ui.card>
