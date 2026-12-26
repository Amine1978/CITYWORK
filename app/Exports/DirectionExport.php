<?php

namespace App\Exports;

use App\Exports\Feuilles\TableauFeuille;
use App\Models\Centre;
use App\Services\Direction\PeriodeDirection;
use App\Support\Money;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;

/**
 * Tableau de bord de direction (.xlsx) : une feuille par analyse.
 */
final class DirectionExport implements Export, WithMultipleSheets, WithProperties
{
    /**
     * @param  array{synthese: array<string, mixed>, resultat: array<string, mixed>, revenus: array<string, mixed>, recurrent: array<string, mixed>, tresorerie: array<string, mixed>, activite: array<string, mixed>}  $d  RapportDirection::complet()
     */
    public function __construct(private readonly PeriodeDirection $p, private readonly array $d) {}

    public function sheets(): array
    {
        $t = fn (string $cle, array $r = []): string => __('direction.excel.'.$cle, $r);
        $m = fn (int $millimes): Money => Money::ofMillimes($millimes);
        $etendue = [$t('etendue', ['periode' => $this->p->vueLabel()])];
        ['synthese' => $s, 'resultat' => $res, 'revenus' => $rev, 'recurrent' => $rec, 'tresorerie' => $tre, 'activite' => $act] = $this->d;
        $part = fn (array $l): array => [$l['libelle'], $l['montant'], $l['part']];
        $com = $act['commercial'];

        return [
            new TableauFeuille($t('ca'), [
                [$t('mois'), 'texte'], [$t('ca_ht'), 'montant'], [$t('ca_n1'), 'montant'], [$t('objectif'), 'montant'], [$t('ecart'), 'montant'],
                [$t('occupation'), 'pourcent'], [$t('objectif_occupation'), 'pourcent'], [$t('nouveaux'), 'entier'], [$t('objectif_nouveaux'), 'entier'],
            ], array_map(fn (array $l) => [
                $l['libelle'].' '.substr($l['cle'], 0, 4), $l['passe'] ? $l['ca'] : null, $l['ca_n1'], $l['objectif'], $l['ecart'],
                $l['occupation'], $l['objectif_occupation'], $l['nouveaux'], $l['objectif_nouveaux'],
            ], $s['suivi']), null, [$t('note_ca'), $t('note_projection', ['montant' => $s['projection']['projection']->format()])]),

            new TableauFeuille($t('resultat'), [[$t('mois'), 'texte'], [$t('ca_ht'), 'montant'], [$t('charges'), 'montant'], [$t('resultat'), 'montant'], [$t('marge'), 'pourcent']],
                array_map(fn (array $l) => [$l['libelle'], $l['ca'], $l['charges'], $l['resultat'], $l['marge']], $res['evolution']),
                [$t('total'), $res['annee']['ca'], $res['annee']['charges'], $res['annee']['resultat'], $res['annee']['marge']], [__('direction.resultat.note')]),
            new TableauFeuille($t('par_categorie'), [[$t('categorie'), 'texte'], [$t('depense'), 'montant'], [$t('part'), 'pourcent'], [$t('budget'), 'montant'], [$t('ecart'), 'montant']],
                array_map(fn (array $l) => [$l['libelle'], $l['montant'], $l['part'], $l['budget'], $l['ecart']], $res['categories']), null, $etendue),
            new TableauFeuille($t('sorties_prevues'), [
                [$t('mois'), 'texte'], [$t('entrees'), 'montant'], [$t('depenses'), 'montant'], [$t('recurrentes'), 'montant'], [$t('effets_emis'), 'montant'],
                [$t('retenues'), 'montant'], [$t('sorties'), 'montant'], [$t('solde'), 'montant'],
            ], array_map(fn (array $l) => [$l['libelle'], $l['entrees'], $l['depenses'], $l['recurrentes'], $l['effets'], $l['retenues'], $l['total'], $l['solde']], $res['previsions']), null,
                [__('direction.resultat.note_previsions', ['entrees' => $res['retard_entrees']->format(), 'sorties' => $res['retard_sorties']->format()])]),

            new TableauFeuille($t('repartition'), [[$t('activite'), 'texte'], [$t('ca_ht'), 'montant'], [$t('part'), 'pourcent']],
                array_map($part, $rev['activites']), [$t('total'), $rev['total'], null], $etendue),
            new TableauFeuille($t('formules'), [[$t('formule'), 'texte'], [$t('ca_ht'), 'montant'], [$t('part'), 'pourcent']],
                array_map($part, $rev['formules']), [$t('total'), $rev['total'], null], $etendue),
            new TableauFeuille($t('clients'), [[$t('client'), 'texte'], [$t('ca_ht'), 'montant'], [$t('part'), 'pourcent']],
                array_map(fn (array $c) => [$c['nom'], $c['montant'], $c['part']], $rev['premiers']['clients']), null, $etendue),

            new TableauFeuille($t('recurrent'), [
                [$t('mois'), 'texte'], [$t('revenu'), 'montant'], [$t('nb_clients'), 'entier'], [$t('mvt_nouveaux'), 'montant'], [$t('hausses'), 'montant'],
                [$t('baisses'), 'montant'], [$t('departs'), 'montant'], [$t('nouveaux'), 'entier'], [$t('nb_departs'), 'entier'],
            ], array_map(fn (array $l) => [
                $l['libelle'], $m($l['revenu']), $l['clients'], $m($l['nouveaux']), $m($l['hausses']), $m(-$l['baisses']), $m(-$l['departs']), $l['nb_nouveaux'], $l['nb_departs'],
            ], $rec['mouvements']), null, [$t('note_recurrent')]),

            new TableauFeuille($t('impayes'), [[$t('anciennete'), 'texte'], [$t('nb_pieces'), 'entier'], [$t('reste'), 'montant'], [$t('part'), 'pourcent']],
                array_map(fn (array $l) => [$l['libelle'], $l['nombre'], $l['montant'], $l['part']], $tre['impayes']['tranches']),
                [$t('total'), $tre['impayes']['nombre'], $tre['impayes']['total'], null], [$t('situation', ['date' => $this->p->au->format('d/m/Y')])]),
            new TableauFeuille($t('previsions'), [
                [$t('mois'), 'texte'], [$t('factures'), 'montant'], [$t('abonnements'), 'montant'], [$t('effets'), 'montant'], [$t('total'), 'montant'],
            ], array_map(fn (array $l) => [$l['libelle'], $l['factures'], $l['abonnements'], $l['effets'], $l['total']], $tre['previsions']['mois']), null,
                [$t('note_previsions', ['retard' => $tre['previsions']['retard']->format()])]),

            new TableauFeuille($t('bureaux'), [[$t('bureau'), 'texte'], [$t('occupant'), 'texte'], [$t('loyer'), 'montant'], [$t('jusquau'), 'date']],
                array_map(fn (array $b) => [$b['intitule'], $b['occupant'], $b['loyer'], $b['jusquau']], $act['bureaux']['bureaux']),
                [$t('total'), null, $act['bureaux']['loyers'], null], [$t('situation', ['date' => $this->p->au->format('d/m/Y')])]),
            new TableauFeuille($t('salles'), [[$t('salle'), 'texte'], [$t('demi_journees'), 'entier'], [$t('occupation'), 'pourcent'], [$t('ca_ht'), 'montant']],
                array_map(fn (array $l) => [$l['nom'], $l['demi_journees'], $l['taux'], $l['montant']], $act['salles']['salles']),
                [$t('total'), $act['salles']['demi_journees'], $act['salles']['taux'], $act['salles']['montant']], $etendue),
            new TableauFeuille($t('prospects'), [[$t('source'), 'texte'], [$t('recus'), 'entier'], [$t('gagnes'), 'entier'], [$t('perdus'), 'entier'], [$t('conversion'), 'pourcent']],
                array_map(fn (array $l) => [__('prospects.sources.'.$l['source']), $l['total'], $l['gagnes'], $l['perdus'], $l['taux']], $com['periode']['sources']),
                [$t('total'), $com['periode']['total'], $com['periode']['gagnes'], $com['periode']['perdus'], $com['periode']['taux']], $etendue),
        ];
    }

    public function properties(): array
    {
        $centre = Centre::current()->nom;

        return ['creator' => $centre, 'company' => $centre, 'title' => __('direction.rapport.titre', ['mois' => mb_strtolower($this->p->moisLabel())])];
    }
}
