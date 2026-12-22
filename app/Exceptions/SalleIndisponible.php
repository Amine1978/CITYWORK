<?php

namespace App\Exceptions;

use App\Models\ReservationSalle;
use App\Support\Fmt;
use DomainException;

/**
 * Créneau déjà pris : le message nomme le client et le créneau en conflit.
 */
class SalleIndisponible extends DomainException
{
    public function __construct(public readonly ReservationSalle $conflit)
    {
        parent::__construct(__('salles.errors.conflict', [
            'salle' => $conflit->salle->nom,
            'client' => $conflit->client->raison_sociale,
            'date' => Fmt::date($conflit->date),
            'creneau' => mb_strtolower($conflit->creneau->label()),
        ]));
    }
}
