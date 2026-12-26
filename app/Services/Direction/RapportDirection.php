<?php

namespace App\Services\Direction;

use App\Models\Centre;
use App\Services\Documents\PdfRenderer;
use App\Services\Marque;
use App\Support\Charte\Charte;
use App\Support\Money;

/**
 * Données du tableau de bord de direction, communes à la page, au rapport PDF et à l'export
 * Excel : les trois montrent toujours les mêmes chiffres.
 */
final class RapportDirection
{
    public function __construct(
        private readonly ChiffreAffaires $ca,
        private readonly RevenuRecurrent $recurrent,
        private readonly Encours $encours,
        private readonly Exploitation $exploitation,
        private readonly Objectifs $objectifs,
        private readonly Resultat $resultat,
    ) {}

    /**
     * Indicateurs clés, comparés à la même période un an plus tôt.
     *
     * @return array<string, mixed>
     */
    public function synthese(PeriodeDirection $p): array
    {
        $n1 = PeriodeDirection::unAnAvant(...);
        $janvier = $p->mois->startOfYear();
        $mois = $this->ca->total($p->mois, $p->au);
        $moisN1 = $this->ca->total($n1($p->mois), $n1($p->au));
        $annee = $this->ca->total($janvier, $p->au);
        $anneeN1 = $this->ca->total($n1($janvier), $n1($p->au));
        $recurrent = $this->recurrent->au($p->au);
        $veille = $this->recurrent->au($p->mois->subDay());
        $suivi = $this->objectifs->suivi($p);
        $courant = $suivi[$p->mois->month - 1];
        $ecoules = array_slice($suivi, 0, $p->mois->month);
        $fixes = [];
        foreach ($ecoules as $ligne) {
            if ($ligne['objectif'] !== null) {
                $fixes[] = $ligne['objectif']->millimes;
            }
        }

        return [
            'mois' => ['montant' => $mois, 'n1' => $moisN1, 'evolution' => ChiffreAffaires::evolution($mois, $moisN1), 'objectif' => $courant['objectif']],
            'annee' => ['montant' => $annee, 'n1' => $anneeN1, 'evolution' => ChiffreAffaires::evolution($annee, $anneeN1),
                'objectif' => $fixes === [] ? null : Money::ofMillimes(array_sum($fixes))],
            'encaisse' => $this->encours->encaisse($p->mois, $p->au),
            'recurrent' => $recurrent + ['evolution' => ChiffreAffaires::evolution($recurrent['revenu'], $veille['revenu'])],
            'impayes' => $this->encours->impayes($p->au),
            'occupation' => $courant['occupation'],
            'objectif_occupation' => $courant['objectif_occupation'],
            'nouveaux' => $courant['nouveaux'],
            'objectif_nouveaux' => $courant['objectif_nouveaux'],
            'memoires' => $this->ca->memoiresEnAttente(),
            'suivi' => $suivi,
            'projection' => $this->objectifs->projection($p),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function revenus(PeriodeDirection $p): array
    {
        return ['total' => $this->ca->total($p->du(), $p->au)] + $this->ca->repartition($p->du(), $p->au)
            + ['premiers' => $this->ca->premiersClients($p->du(), $p->au)];
    }

    /**
     * @return array<string, mixed>
     */
    public function recurrent(PeriodeDirection $p): array
    {
        return $this->recurrent->au($p->au) + [
            'mouvements' => $this->recurrent->mouvements($p->au),
            'fidelite' => $this->recurrent->fidelite($p->au),
            'a_renouveler' => $this->recurrent->aRenouveler($p->aujourdhui),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function tresorerie(PeriodeDirection $p): array
    {
        $n1 = PeriodeDirection::unAnAvant(...);
        $du = $p->mois->subMonthsNoOverflow(11);

        return [
            'impayes' => $this->encours->impayes($p->au),
            'delai' => $this->encours->delaiPaiement($du, $p->au),
            'delai_n1' => $this->encours->delaiPaiement($n1($du), $n1($p->au)),
            'previsions' => $this->encours->previsions($p->aujourdhui),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function activite(PeriodeDirection $p): array
    {
        return [
            'bureaux' => $this->exploitation->bureaux($p->au),
            'salles' => $this->exploitation->salles($p->du(), $p->au),
            'commercial' => $this->exploitation->commercial($p->du(), $p->au),
        ];
    }

    /**
     * Résultat, dépenses par catégorie et trésorerie à venir (encaissements moins sorties).
     *
     * @return array<string, mixed>
     */
    public function resultat(PeriodeDirection $p): array
    {
        $entrees = $this->encours->previsions($p->aujourdhui);
        $sorties = $this->resultat->sorties($p->aujourdhui);
        $previsions = [];
        foreach ($entrees['mois'] as $i => $e) {
            $s = $sorties['mois'][$i];
            $previsions[] = $s + ['entrees' => $e['total'], 'solde' => $e['total']->minus($s['total'])];
        }

        return $this->resultat->au($p) + ['previsions' => $previsions, 'retard_entrees' => $entrees['retard'], 'retard_sorties' => $sorties['retard'],
            'total_entrees' => $entrees['total'], 'total_sorties' => $sorties['total']];
    }

    /**
     * @return array{synthese: array<string, mixed>, resultat: array<string, mixed>, revenus: array<string, mixed>, recurrent: array<string, mixed>, tresorerie: array<string, mixed>, activite: array<string, mixed>}
     */
    public function complet(PeriodeDirection $p): array
    {
        return [
            'synthese' => $this->synthese($p),
            'resultat' => $this->resultat($p),
            'revenus' => $this->revenus($p),
            'recurrent' => $this->recurrent($p),
            'tresorerie' => $this->tresorerie($p),
            'activite' => $this->activite($p),
        ];
    }

    public function pdf(PeriodeDirection $p): string
    {
        return app(PdfRenderer::class)->contenu('documents.rapport-direction', [
            'p' => $p,
            'd' => $this->complet($p),
            'centre' => Centre::current(),
            'logo' => app(Marque::class)->dataUri(),
            'couleurs' => Charte::documents(),
        ], $this->titre($p));
    }

    public function titre(PeriodeDirection $p): string
    {
        return __('direction.rapport.titre', ['mois' => mb_strtolower($p->moisLabel())]);
    }

    public function fichier(PeriodeDirection $p): string
    {
        return 'rapport-direction-'.$p->cle();
    }
}
