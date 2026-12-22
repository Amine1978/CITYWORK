<?php

namespace App\Enums;

/**
 * Créneau de réservation d'une salle de réunion : matin, après-midi ou journée entière.
 */
enum Creneau: string
{
    case Matin = 'matin';
    case ApresMidi = 'apres_midi';
    case Journee = 'journee';

    public function label(): string
    {
        return __('salles.creneaux.'.$this->value);
    }

    /** Nombre de demi-journées (forfait inclus). */
    public function demiJournees(): int
    {
        return $this === self::Journee ? 2 : 1;
    }

    /**
     * Demi-journées occupées : matin, apres_midi.
     *
     * @return list<self>
     */
    public function demis(): array
    {
        return $this === self::Journee ? [self::Matin, self::ApresMidi] : [$this];
    }

    public function chevauche(self $autre): bool
    {
        return array_intersect(array_map(fn (self $c) => $c->value, $this->demis()), array_map(fn (self $c) => $c->value, $autre->demis())) !== [];
    }

    public function debut(): string
    {
        return (string) config('citywork.salles.horaires.'.($this === self::ApresMidi ? 'apres_midi' : 'matin'))[0];
    }

    public function fin(): string
    {
        return (string) config('citywork.salles.horaires.'.($this === self::Matin ? 'matin' : 'apres_midi'))[1];
    }

    public function horaires(): string
    {
        $h = function (string $hhmm): string {
            [$heure, $minutes] = explode(':', $hhmm);

            return ((int) $heure).' h'.($minutes !== '00' ? ' '.$minutes : '');
        };

        return __('salles.hours', ['debut' => $h($this->debut()), 'fin' => $h($this->fin())]);
    }
}
