<?php

namespace App\Services\Rapprochement;

use App\Models\Facture;

/**
 * Facture proposée pour un crédit du relevé, avec le détail du score.
 */
final readonly class Suggestion
{
    /**
     * @param  list<string>  $raisons  clés de traduction rapprochement.reasons.*
     */
    public function __construct(
        public Facture $facture,
        public int $score,
        public array $raisons,
    ) {}
}
