{{-- Rapport de direction (PDF DomPDF) : mise en page en tableaux, barres dessinées en HTML. --}}
@php
    $s = $d['synthese']; $res = $d['resultat']; $rev = $d['revenus']; $rec = $d['recurrent']; $tre = $d['tresorerie']; $act = $d['activite'];
    $prim = '#'.$couleurs['primaire'];
    $pct = fn ($v) => $v === null ? '—' : str_replace('.', ',', (string) $v).' %';
    $evo = fn ($v) => $v === null ? __('direction.kpi.no_n1') : __('direction.rapport.evolution', ['signe' => $v > 0 ? '+' : '', 'taux' => str_replace('.', ',', (string) $v)]);
    $m = fn (int $v) => \App\Support\Money::ofMillimes($v)->format(false);
    $max = max(1, ...array_map(fn ($l) => max($l['ca']->millimes, $l['ca_n1']->millimes, $l['objectif']?->millimes ?? 0), $s['suivi']));
    $h = fn (int $v) => max(0, (int) round($v * 80 / $max));
    $jour = $p->au->format('d/m/Y');
@endphp
<style>
    .rd { width: 184mm; font-size: 9px; line-height: 1.35; color: #16252B; }
    .rd table { width: 100%; border-collapse: collapse; }
    .rd h1 { font-size: 17px; margin: 0; color: #{{ $couleurs['secondaire'] }}; }
    .rd h2 { font-size: 11.5px; margin: 14px 0 5px; padding-bottom: 3px; border-bottom: 1.5px solid {{ $prim }}; color: #{{ $couleurs['secondaire'] }}; }
    .rd .muted { color: #5B6B72; font-size: 8px; }
    .rd .kpi td { width: 33.3%; padding: 7px 9px; background: #{{ $couleurs['fond'] }}; border: 3px solid #fff; vertical-align: top; }
    .rd .kpi .v { font-size: 13px; font-weight: bold; }
    .rd .t th { text-align: right; font-size: 8px; color: #5B6B72; padding: 3px 4px; border-bottom: 1px solid #CBD5E1; }
    .rd .t td { text-align: right; padding: 3px 4px; border-bottom: 1px solid #EEF2F4; }
    .rd .t th:first-child, .rd .t td:first-child { text-align: left; }
    .rd .t tr.tot td { font-weight: bold; border-top: 1px solid #94A3B8; }
    .rd .deux > tbody > tr > td { width: 50%; vertical-align: top; }
    .rd .g { padding-right: 8px; } .rd .r { padding-left: 8px; }
    .rd .barres td { vertical-align: bottom; text-align: center; padding: 0 1px; }
    .rd tr { page-break-inside: avoid; }
</style>
<div class="rd">
    <table><tr>
        <td style="vertical-align: middle"><h1>{{ __('direction.rapport.titre', ['mois' => mb_strtolower($p->moisLabel())]) }}</h1>
            <span class="muted">{{ $centre->nom }} · {{ __('direction.rapport.confidentiel', ['date' => $p->aujourdhui->format('d/m/Y')]) }}</span></td>
        <td style="text-align: right; width: 130px">@if ($logo)<img src="{{ $logo }}" alt="" style="max-height: 42px; max-width: 120px">@endif</td>
    </tr></table>

    <table class="kpi" style="margin-top: 8px">
        <tr>
            <td><div class="muted">{{ __('direction.kpi.mois', ['mois' => mb_strtolower($p->moisLabel())]) }}</div><div class="v">{{ $s['mois']['montant']->format() }}</div><div class="muted">{{ $evo($s['mois']['evolution']) }}@if ($s['mois']['objectif']) · {{ __('direction.objectif') }} {{ $s['mois']['objectif']->format() }}@endif</div></td>
            <td><div class="muted">{{ __('direction.kpi.annee', ['annee' => $p->mois->year]) }}</div><div class="v">{{ $s['annee']['montant']->format() }}</div><div class="muted">{{ $evo($s['annee']['evolution']) }}</div></td>
            <td><div class="muted">{{ __('direction.projection.title', ['annee' => $p->mois->year]) }}</div><div class="v">{{ $s['projection']['projection']->format() }}</div><div class="muted">@if ($s['projection']['objectif']){{ __('direction.projection.goal', ['montant' => $s['projection']['objectif']->format()]) }}@endif</div></td>
        </tr>
        <tr>
            <td><div class="muted">{{ __('direction.kpi.recurrent') }}</div><div class="v">{{ $rec['revenu']->format() }}</div><div class="muted">{{ trans_choice('direction.kpi.clients', $rec['clients'], ['count' => $rec['clients']]) }}</div></td>
            <td><div class="muted">{{ __('direction.kpi.impayes', ['date' => $jour]) }}</div><div class="v">{{ $s['impayes']['total']->format() }}</div><div class="muted">{{ $s['impayes']['nombre_retard'] > 0 ? __('direction.kpi.retard', ['montant' => $s['impayes']['retard']->format()]) : __('direction.kpi.no_retard') }}</div></td>
            <td><div class="muted">{{ __('direction.objectifs.occupation_label') }}</div><div class="v">{{ $pct($s['occupation']) }}</div><div class="muted">{{ __('direction.activite.occupes', ['occupes' => $act['bureaux']['occupes'], 'nombre' => $act['bureaux']['nombre'], 'date' => $jour]) }}</div></td>
        </tr>
    </table>

    <h2>{{ __('direction.ca.title', ['annee' => $p->mois->year]) }}</h2>
    <table class="barres"><tr>
        @foreach ($s['suivi'] as $l)
            <td style="height: 84px; width: 8.3%"><table style="width: 26px; margin: 0 auto"><tr>
                <td><div style="width: 11px; height: {{ $l['passe'] ? $h($l['ca']->millimes) : 0 }}px; background: {{ $prim }}"></div></td>
                <td><div style="width: 11px; height: {{ $h($l['ca_n1']->millimes) }}px; background: #CBD5E1"></div></td>
            </tr></table></td>
        @endforeach
    </tr><tr>@foreach ($s['suivi'] as $l)<td style="border-top: 1px solid #94A3B8; padding-top: 2px" class="muted">{{ $l['libelle'] }}</td>@endforeach</tr></table>
    <p class="muted" style="margin: 3px 0 6px"><span style="color: {{ $prim }}">■</span> {{ $p->mois->year }} &nbsp; <span style="color: #CBD5E1">■</span> {{ $p->mois->year - 1 }} &nbsp; {{ __('direction.ca.hint') }}</p>
    <table class="t">
        <tr><th>{{ __('direction.month') }}</th>@foreach (['ca_ht', 'ca_n1', 'objectif', 'ecart', 'occupation', 'nouveaux'] as $c)<th>{{ __('direction.excel.'.$c) }}</th>@endforeach</tr>
        @foreach ($s['suivi'] as $l)
            <tr><td>{{ $l['libelle'] }}</td><td>{{ $l['passe'] ? $l['ca']->format(false) : '—' }}</td><td>{{ $l['ca_n1']->format(false) }}</td><td>{{ $l['objectif']?->format(false) ?? '—' }}</td><td>{{ $l['ecart']?->format(false) ?? '—' }}</td><td>{{ $pct($l['occupation']) }}</td><td>{{ $l['nouveaux'] ?? '—' }}</td></tr>
        @endforeach
    </table>

    <h2 style="page-break-before: always">{{ __('direction.resultat.evolution', ['annee' => $p->mois->year]) }}</h2>
    <table class="kpi"><tr>
        <td><div class="muted">{{ __('direction.resultat.du_mois', ['mois' => mb_strtolower($p->moisLabel())]) }}</div><div class="v">{{ $res['mois']['resultat']->format() }}</div><div class="muted">{{ __('direction.excel.marge') }} : {{ $pct($res['mois']['marge']) }}</div></td>
        <td><div class="muted">{{ __('direction.resultat.de_annee', ['annee' => $p->mois->year]) }}</div><div class="v">{{ $res['annee']['resultat']->format() }}</div><div class="muted">{{ __('direction.excel.marge') }} : {{ $pct($res['annee']['marge']) }}</div></td>
        <td><div class="muted">{{ __('direction.resultat.charges_annee', ['annee' => $p->mois->year]) }}</div><div class="v">{{ $res['annee']['charges']->format() }}</div></td>
    </tr></table>
    <table class="t" style="margin-top: 6px"><tr><th>{{ __('direction.month') }}</th>@foreach (['ca_ht', 'charges', 'resultat', 'marge'] as $c)<th>{{ __('direction.excel.'.$c) }}</th>@endforeach</tr>
        @foreach ($res['evolution'] as $l)<tr><td>{{ $l['libelle'] }}</td><td>{{ $l['ca']->format(false) }}</td><td>{{ $l['charges']->format(false) }}</td><td>{{ $l['resultat']->format(false) }}</td><td>{{ $pct($l['marge']) }}</td></tr>@endforeach</table>
    <p class="muted">{{ __('direction.resultat.note') }}@if ($res['a_confirmer'] > 0) {{ trans_choice('direction.resultat.a_confirmer', $res['a_confirmer'], ['count' => $res['a_confirmer']]) }}@endif</p>

    <h2>{{ __('direction.resultat.categories') }}</h2>
    <table class="t"><tr><th>{{ $p->vueLabel() }}</th>@foreach (['depense', 'part', 'budget', 'ecart'] as $c)<th>{{ __('direction.excel.'.$c) }}</th>@endforeach</tr>
        @forelse ($res['categories'] as $l)<tr><td>{{ $l['libelle'] }}</td><td>{{ $l['montant']->format(false) }}</td><td>{{ $pct($l['part']) }}</td><td>{{ $l['budget']?->format(false) ?? '—' }}</td><td>{{ $l['ecart']?->format(false) ?? '—' }}</td></tr>@empty<tr><td colspan="5">{{ __('direction.resultat.aucune') }}</td></tr>@endforelse</table>

    <h2>{{ __('direction.resultat.previsions') }}</h2>
    <table class="t"><tr><th>{{ __('direction.month') }}</th>@foreach (['entrees', 'depenses', 'recurrentes', 'effets_emis', 'retenues', 'sorties', 'solde'] as $c)<th>{{ __('direction.excel.'.$c) }}</th>@endforeach</tr>
        @foreach ($res['previsions'] as $l)<tr><td>{{ $l['libelle'] }}</td>@foreach (['entrees', 'depenses', 'recurrentes', 'effets', 'retenues', 'total', 'solde'] as $c)<td>{{ $l[$c]->format(false) }}</td>@endforeach</tr>@endforeach</table>
    <p class="muted">{{ __('direction.resultat.note_previsions', ['entrees' => $res['retard_entrees']->format(), 'sorties' => $res['retard_sorties']->format()]) }}</p>

    <table class="deux" style="page-break-before: always"><tbody><tr>
        @foreach (['activites' => 'g', 'formules' => 'r'] as $cle => $classe)
            <td class="{{ $classe }}"><h2>{{ __('direction.ca.title', ['annee' => '']) }} {{ mb_strtolower(__('direction.ca.'.$cle)) }}</h2>
                <table class="t"><tr><th>{{ $p->vueLabel() }}</th><th>{{ __('direction.excel.ca_ht') }}</th><th>{{ __('direction.excel.part') }}</th></tr>
                    @foreach ($rev[$cle] as $l)<tr><td>{{ $l['libelle'] }}</td><td>{{ $l['montant']->format(false) }}</td><td>{{ $pct($l['part']) }}</td></tr>@endforeach
                    <tr class="tot"><td>{{ __('direction.excel.total') }}</td><td>{{ $rev['total']->format(false) }}</td><td></td></tr></table></td>
        @endforeach
    </tr></tbody></table>

    <h2>{{ __('direction.ca.clients') }}</h2>
    <table class="t"><tr><th>{{ __('direction.excel.client') }}</th><th>{{ __('direction.excel.ca_ht') }}</th><th>{{ __('direction.excel.part') }}</th></tr>
        @foreach ($rev['premiers']['clients'] as $l)<tr><td>{{ $l['nom'] }}</td><td>{{ $l['montant']->format(false) }}</td><td>{{ $pct($l['part']) }}</td></tr>@endforeach</table>

    <h2>{{ __('direction.onglets.recurrent') }}</h2>
    <p style="margin: 0 0 4px">{{ __('direction.recurrent.renouvellement') }} : <strong>{{ $pct($rec['fidelite']['taux']) }}</strong> · {{ __('direction.recurrent.depart') }} : <strong>{{ $pct($rec['fidelite']['taux_depart']) }}</strong> · {{ __('direction.recurrent.a_renouveler') }} : <strong>{{ $rec['a_renouveler']['revenu']->format() }}</strong></p>
    <table class="t"><tr><th>{{ __('direction.month') }}</th>@foreach (['revenu', 'nb_clients', 'mvt_nouveaux', 'hausses', 'baisses', 'departs'] as $c)<th>{{ __('direction.excel.'.$c) }}</th>@endforeach</tr>
        @foreach ($rec['mouvements'] as $l)<tr><td>{{ $l['libelle'] }}</td><td>{{ $m($l['revenu']) }}</td><td>{{ $l['clients'] }}</td><td>{{ $m($l['nouveaux']) }}</td><td>{{ $m($l['hausses']) }}</td><td>{{ $m(-$l['baisses']) }}</td><td>{{ $m(-$l['departs']) }}</td></tr>@endforeach</table>

    <table class="deux" style="page-break-before: always"><tbody><tr>
        <td class="g"><h2>{{ __('direction.tresorerie.anciennete') }}</h2>
            <table class="t"><tr><th>{{ __('direction.excel.situation', ['date' => $jour]) }}</th><th>{{ __('direction.excel.nb_pieces') }}</th><th>{{ __('direction.excel.reste') }}</th></tr>
                @foreach ($tre['impayes']['tranches'] as $l)<tr><td>{{ $l['libelle'] }}</td><td>{{ $l['nombre'] }}</td><td>{{ $l['montant']->format(false) }}</td></tr>@endforeach
                <tr class="tot"><td>{{ __('direction.excel.total') }}</td><td>{{ $tre['impayes']['nombre'] }}</td><td>{{ $tre['impayes']['total']->format(false) }}</td></tr></table>
            <p class="muted">{{ __('direction.tresorerie.delai') }} : {{ $tre['delai'] === null ? '—' : trans_choice('direction.tresorerie.jours', $tre['delai'], ['count' => $tre['delai']]) }}</p></td>
        <td class="r"><h2>{{ __('direction.tresorerie.debiteurs') }}</h2>
            <table class="t"><tr><th>{{ __('direction.excel.client') }}</th><th>{{ __('direction.excel.reste') }}</th><th>{{ __('direction.tresorerie.retard') }}</th></tr>
                @foreach ($tre['impayes']['clients'] as $c)<tr><td>{{ $c['nom'] }}</td><td>{{ $c['reste']->format(false) }}</td><td>{{ $c['retard']->format(false) }}</td></tr>@endforeach</table></td>
    </tr></tbody></table>

    <h2>{{ __('direction.tresorerie.previsions') }}</h2>
    <table class="t"><tr><th>{{ __('direction.month') }}</th>@foreach (['factures', 'abonnements', 'effets', 'total'] as $c)<th>{{ __('direction.excel.'.$c) }}</th>@endforeach</tr>
        @foreach ($tre['previsions']['mois'] as $l)<tr><td>{{ $l['libelle'] }}</td>@foreach (['factures', 'abonnements', 'effets', 'total'] as $c)<td>{{ $l[$c]->format(false) }}</td>@endforeach</tr>@endforeach</table>
    <p class="muted">{{ __('direction.tresorerie.previsions_hint', ['date' => $p->aujourdhui->format('d/m/Y')]) }} {{ __('direction.excel.note_previsions', ['retard' => $tre['previsions']['retard']->format()]) }}</p>

    <h2>{{ __('direction.excel.bureaux') }}</h2>
    <table class="t"><tr><th>{{ __('direction.excel.bureau') }}</th><th style="text-align: left">{{ __('direction.excel.occupant') }}</th><th>{{ __('direction.excel.loyer') }}</th><th>{{ __('direction.excel.jusquau') }}</th></tr>
        @foreach ($act['bureaux']['bureaux'] as $l)<tr><td>{{ $l['intitule'] }}</td><td style="text-align: left">{{ $l['occupant'] ?? __('direction.activite.vide') }}</td><td>{{ $l['loyer']?->format(false) ?? '—' }}</td><td>{{ $l['jusquau']?->format('d/m/Y') ?? '—' }}</td></tr>@endforeach</table>

    <table class="deux"><tbody><tr>
        <td class="g"><h2>{{ __('direction.excel.salles') }}</h2>
            <table class="t"><tr><th>{{ __('direction.excel.salle') }}</th><th>{{ __('direction.excel.demi_journees') }}</th><th>{{ __('direction.excel.occupation') }}</th></tr>
                @foreach ($act['salles']['salles'] as $l)<tr><td>{{ $l['nom'] }}</td><td>{{ $l['demi_journees'] }}</td><td>{{ $pct($l['taux']) }}</td></tr>@endforeach</table></td>
        <td class="r"><h2>{{ __('direction.excel.prospects') }}</h2>
            <table class="t"><tr><th>{{ __('direction.excel.source') }}</th><th>{{ __('direction.excel.recus') }}</th><th>{{ __('direction.excel.gagnes') }}</th><th>{{ __('direction.excel.conversion') }}</th></tr>
                @foreach ($act['commercial']['periode']['sources'] as $l)<tr><td>{{ __('prospects.sources.'.$l['source']) }}</td><td>{{ $l['total'] }}</td><td>{{ $l['gagnes'] }}</td><td>{{ $pct($l['taux']) }}</td></tr>@endforeach</table></td>
    </tr></tbody></table>
</div>
