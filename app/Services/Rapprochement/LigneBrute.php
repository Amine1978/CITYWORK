<?php

namespace App\Services\Rapprochement;

use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Opération (crédit ou débit) lue dans un relevé, avant rapprochement.
 */
final readonly class LigneBrute
{
    public function __construct(
        public int $position,
        public CarbonImmutable $date,
        public string $libelle,
        public ?string $reference,
        public ?string $compte,
        public Money $montant,
    ) {}
}
