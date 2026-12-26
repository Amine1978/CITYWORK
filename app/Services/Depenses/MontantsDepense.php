<?php

namespace App\Services\Depenses;

use App\Support\Money;

/**
 * Montants d'une dépense : HT, TVA, timbre, net à payer et coût (la TVA non déductible reste
 * à la charge du centre). Une facture peut porter plusieurs taux : la TVA est calculée sur le
 * HT total de chaque taux, comme sur la facture du fournisseur.
 *
 * @phpstan-type LigneTva array{taux: int|null, ht: int, tva: int}
 */
final readonly class MontantsDepense
{
    /** Taux courants, en centièmes de %. */
    public const TAUX = [1900, 1300, 700, 0];

    /**
     * @param  list<LigneTva>  $lignes  ventilation par taux (taux null : TVA saisie), déduite des totaux si vide
     */
    public function __construct(public Money $ht, public Money $tva, public Money $timbre, private array $lignes = []) {}

    /**
     * Plusieurs taux : les lignes d'un même taux sont réunies ; une TVA saisie est gardée telle quelle.
     *
     * @param  list<array{ht: Money, taux: int|null, tva?: Money}>  $saisie
     */
    public static function parTaux(array $saisie, Money $timbre): self
    {
        $bases = [];
        $lignes = [];
        foreach ($saisie as $l) {
            if ($l['taux'] === null) {
                $lignes[] = ['taux' => null, 'ht' => $l['ht']->millimes, 'tva' => ($l['tva'] ?? Money::zero())->millimes];
            } else {
                $bases[$l['taux']] = ($bases[$l['taux']] ?? 0) + $l['ht']->millimes;
            }
        }
        krsort($bases);
        $calculees = [];
        foreach ($bases as $taux => $ht) {
            $calculees[] = ['taux' => $taux, 'ht' => $ht, 'tva' => Money::ofMillimes($ht)->percent($taux)->millimes];
        }
        $lignes = [...$calculees, ...$lignes];

        return new self(Money::ofMillimes(array_sum(array_column($lignes, 'ht'))), Money::ofMillimes(array_sum(array_column($lignes, 'tva'))), $timbre, $lignes);
    }

    /**
     * @return list<LigneTva>
     */
    public function ventilation(): array
    {
        return $this->lignes !== [] ? $this->lignes : [['taux' => self::tauxDe($this->ht, $this->tva), 'ht' => $this->ht->millimes, 'tva' => $this->tva->millimes]];
    }

    /** Taux courant qui redonne exactement cette TVA, sinon null. */
    public static function tauxDe(Money $ht, Money $tva): ?int
    {
        foreach (self::TAUX as $t) {
            if ($ht->percent($t)->equals($tva)) {
                return $t;
            }
        }

        return null;
    }

    /** À partir du HT et d'un taux en centièmes de %. */
    public static function duHt(Money $ht, int $taux, Money $timbre): self
    {
        return self::parTaux([['ht' => $ht, 'taux' => $taux]], $timbre);
    }

    /** À partir du total payé (TTC et timbre) : le HT est arrondi, la TVA est la différence. */
    public static function duTotal(Money $total, int $taux, Money $timbre): self
    {
        $ttc = $total->minus($timbre);
        $ht = $ttc->multiplyFraction(10000, 10000 + $taux);

        return new self($ht, $ttc->minus($ht), $timbre, [['taux' => $taux, 'ht' => $ht->millimes, 'tva' => $ttc->minus($ht)->millimes]]);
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
