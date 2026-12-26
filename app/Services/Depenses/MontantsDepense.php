<?php

namespace App\Services\Depenses;

use App\Support\Money;

/**
 * Montants d'une dépense : HT, TVA, timbre, net à payer et coût (la TVA non déductible reste
 * à la charge du centre).
 */
final readonly class MontantsDepense
{
    public function __construct(public Money $ht, public Money $tva, public Money $timbre) {}

    /** À partir du HT et d'un taux en centièmes de %. */
    public static function duHt(Money $ht, int $taux, Money $timbre): self
    {
        return new self($ht, $ht->percent($taux), $timbre);
    }

    /** À partir du total payé (TTC et timbre) : le HT est arrondi, la TVA est la différence. */
    public static function duTotal(Money $total, int $taux, Money $timbre): self
    {
        $ttc = $total->minus($timbre);
        $ht = $ttc->multiplyFraction(10000, 10000 + $taux);

        return new self($ht, $ttc->minus($ht), $timbre);
    }

    public function net(): Money
    {
        return $this->ht->plus($this->tva)->plus($this->timbre);
    }

    public function cout(bool $tvaDeductible): Money
    {
        return $tvaDeductible ? $this->ht->plus($this->timbre) : $this->net();
    }
}
