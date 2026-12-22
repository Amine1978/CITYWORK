<?php

namespace App\Exceptions;

use LogicException;

/**
 * Une facture émise ne se modifie ni ne se supprime : les corrections passent par un avoir.
 */
class FactureImmuable extends LogicException
{
    public static function pour(string $numero): self
    {
        return new self(__('factures.errors.immutable', ['numero' => $numero]));
    }
}
