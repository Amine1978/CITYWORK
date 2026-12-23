<?php

namespace App\Services\ElFatoora;

use DomainException;

/**
 * Données manquantes ou invalides pour produire le XML TEIF : la pièce reste « À compléter ».
 */
class TeifIncomplet extends DomainException
{
    /**
     * @param  list<string>  $problemes
     */
    public function __construct(public readonly array $problemes)
    {
        parent::__construct(implode(' ', $problemes));
    }
}
