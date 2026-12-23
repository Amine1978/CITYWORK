<?php

namespace App\Exceptions;

use App\Models\ReservationSalle;
use App\Support\Fmt;
use DomainException;

/**
 * Réservation sur une période refusée : des jours sont déjà pris. Le message liste ces
 * jours, avec le client qui les occupe (accueil) ou sans (portail : datesSeules()).
 */
class PeriodeIndisponible extends DomainException
{
    private const MAX_LISTES = 6;

    /**
     * @param  list<ReservationSalle>  $conflits  un par jour pris
     */
    public function __construct(public readonly array $conflits)
    {
        $jours = array_map(fn (ReservationSalle $r) => __('salles.errors.period_day', [
            'date' => Fmt::date($r->date),
            'creneau' => mb_strtolower($r->creneau->label()),
            'client' => $r->client->raison_sociale,
        ]), $conflits);

        parent::__construct(__('salles.errors.period_conflict', [
            'salle' => $conflits[0]->salle->nom,
            'jours' => self::liste($jours),
        ]));
    }

    /**
     * Message sans le nom des autres clients (portail).
     */
    public function datesSeules(): string
    {
        return __('salles.errors.period_conflict_dates', [
            'jours' => self::liste(array_map(fn (ReservationSalle $r) => Fmt::date($r->date), $this->conflits)),
        ]);
    }

    /**
     * @param  list<string>  $elements
     */
    private static function liste(array $elements): string
    {
        $reste = count($elements) - self::MAX_LISTES;
        $texte = implode(', ', array_slice($elements, 0, self::MAX_LISTES));

        return $reste > 0 ? $texte.' '.trans_choice('salles.errors.period_more', $reste, ['count' => $reste]) : $texte;
    }
}
