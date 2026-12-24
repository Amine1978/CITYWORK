<?php

namespace App\Support;

use App\Models\Centre;
use App\Models\Facture;

/**
 * Retenue à la source : taux proposés (fiche du centre), libellés et calcul du montant
 * sur une pièce, arrondi au millime (demi-supérieur).
 */
final class RetenueSource
{
    public const TTC = 'ttc';

    public const TVA = 'tva';

    /**
     * Taux proposés, en centièmes de % : clé « base:taux » (ex. « ttc:150 »).
     *
     * @return array<string, string> clé => libellé
     */
    public static function options(?Centre $centre = null): array
    {
        $options = [];
        foreach (($centre ?? Centre::current())->tauxRetenues() as $base => $taux) {
            foreach ($taux as $t) {
                $options[$base.':'.$t] = self::libelle($t, $base);
            }
        }

        return $options;
    }

    public static function libelle(int $taux, string $base): string
    {
        $pourcent = rtrim(rtrim(number_format($taux / 100, 2, ',', ''), '0'), ',');

        return __($base === self::TVA ? 'factures.retenue.rate_tva' : 'factures.retenue.rate_ttc', ['taux' => $pourcent]);
    }

    /**
     * Base de la retenue sur la pièce : TTC hors timbre (HT + TVA), ou TVA.
     */
    public static function base(Facture $facture, string $base): Money
    {
        return $base === self::TVA ? $facture->tva : $facture->total_ht->plus($facture->tva);
    }

    public static function montant(Facture $facture, int $taux, string $base): Money
    {
        return self::base($facture, $base)->percent($taux);
    }

    /**
     * « 1,5 » ou « 1.5 » (en %) → 150 (centièmes de %), ou null si invalide.
     */
    public static function parseTaux(string $valeur): ?int
    {
        $v = str_replace(',', '.', trim($valeur));
        if (! preg_match('/^\d{1,3}(\.\d{1,2})?$/', $v)) {
            return null;
        }
        [$e, $d] = array_pad(explode('.', $v), 2, '');
        $taux = (int) $e * 100 + (int) str_pad($d, 2, '0');

        return $taux > 0 && $taux <= 10000 ? $taux : null;
    }
}
