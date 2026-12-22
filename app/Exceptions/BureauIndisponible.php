<?php

namespace App\Exceptions;

use App\Models\Occupation;
use App\Support\Fmt;
use RuntimeException;

/**
 * Le bureau est déjà réservé sur une partie de la période demandée.
 */
class BureauIndisponible extends RuntimeException
{
    public function __construct(public readonly Occupation $conflit)
    {
        parent::__construct(__('bureaux.errors.conflit', [
            'bureau' => $conflit->bureau->intitule,
            'client' => $conflit->client->raison_sociale,
            'du' => Fmt::date($conflit->du),
            'au' => Fmt::date($conflit->au),
        ]));
    }
}
