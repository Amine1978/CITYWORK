<?php

namespace App\Support;

/**
 * Pied de facture ou de devis : Total HT, TVA (sur le total HT, arrondie au millime
 * demi-supérieur), Total TTC, droit de timbre et net à payer.
 */
final class Totaux
{
    private function __construct(
        public readonly Money $ht,
        public readonly int $tauxTva,
        public readonly Money $tva,
        public readonly Money $timbre,
    ) {}

    /**
     * @param  iterable<Money>  $montants  Montants HT des lignes.
     */
    public static function calculer(iterable $montants, ?int $tauxTva = null, ?Money $timbre = null): self
    {
        $ht = Money::zero();
        foreach ($montants as $m) {
            $ht = $ht->plus($m);
        }
        $taux = $tauxTva ?? (int) config('citywork.tva_basis_points');

        return new self($ht, $taux, $ht->percent($taux), $timbre ?? Money::ofMillimes((int) config('citywork.timbre_millimes')));
    }

    public function ttc(): Money
    {
        return $this->ht->plus($this->tva);
    }

    public function net(): Money
    {
        return $this->ttc()->plus($this->timbre);
    }

    /**
     * Colonnes à enregistrer sur la pièce.
     *
     * @return array{taux_tva: int, total_ht: Money, tva: Money, timbre: Money, net: Money}
     */
    public function colonnes(): array
    {
        return [
            'taux_tva' => $this->tauxTva,
            'total_ht' => $this->ht,
            'tva' => $this->tva,
            'timbre' => $this->timbre,
            'net' => $this->net(),
        ];
    }
}
