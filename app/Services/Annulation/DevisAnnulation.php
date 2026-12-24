<?php

namespace App\Services\Annulation;

use App\Models\Facture;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Ce que coûterait une annulation, calculé avant de confirmer : montant de référence,
 * préavis, frais proposés, pièces à annuler et éventuel blocage.
 */
final readonly class DevisAnnulation
{
    /**
     * @param  Collection<int, Facture>  $pieces  pièces non réglées à annuler
     */
    public function __construct(
        public string $libelle,
        public Money $reference,
        public int $taux,
        public CarbonImmutable $limite,
        public bool $gratuit,
        public Money $frais,
        public Collection $pieces,
        public ?string $blocage = null,
    ) {}

    public function possible(): bool
    {
        return $this->blocage === null;
    }
}
