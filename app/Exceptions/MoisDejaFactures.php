<?php

namespace App\Exceptions;

use App\Support\Fmt;
use DomainException;

/**
 * Facturation d'abonnement refusée : des mois demandés sont déjà couverts par une pièce.
 */
class MoisDejaFactures extends DomainException
{
    /**
     * @param  list<string>  $mois  AAAA-MM
     */
    public function __construct(public readonly array $mois)
    {
        parent::__construct(trans_choice('factures.avance.errors.already', count($mois), [
            'mois' => implode(', ', array_map(fn (string $m) => mb_strtolower(Fmt::mois($m)), $mois)),
        ]));
    }
}
