<?php

namespace App\Services\Rapprochement;

/**
 * Résultat de la lecture d'un relevé : crédits retenus et lignes écartées.
 */
final readonly class LectureReleve
{
    /**
     * @param  list<LigneBrute>  $lignes  crédits des comptes clients (411…)
     */
    public function __construct(
        public array $lignes,
        public int $lignesLues,
        public int $ignoreesDebit,
        public int $ignoreesCompte,
    ) {}
}
