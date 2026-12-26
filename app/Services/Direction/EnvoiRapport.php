<?php

namespace App\Services\Direction;

use App\Jobs\EnvoyerRapportDirection;
use App\Models\RapportEnvoi;
use Carbon\CarbonImmutable;

/**
 * Envoi du rapport de direction : automatique au début du mois (rapport du mois écoulé)
 * ou à la demande, aux destinataires réglés dans Paramètres → Direction.
 */
final class EnvoiRapport
{
    /** Dernier jour du mois où un envoi automatique manqué est encore rattrapé. */
    public const RATTRAPAGE_JOUR = 7;

    /**
     * @return list<string>
     */
    public static function destinataires(): array
    {
        return array_values(array_filter((array) config('citywork.direction.destinataires'), 'is_string'));
    }

    /**
     * Envoi automatique du mois écoulé, une seule fois. Rien si l'option est inactive, sans
     * destinataire, déjà envoyé, ou après le 7 du mois (option activée tardivement).
     */
    public function automatique(?CarbonImmutable $aujourdhui = null): ?RapportEnvoi
    {
        $aujourdhui ??= CarbonImmutable::today();
        if (! config('citywork.direction.rapport_actif') || self::destinataires() === [] || $aujourdhui->day > self::RATTRAPAGE_JOUR) {
            return null;
        }
        $mois = $aujourdhui->startOfMonth()->subMonthNoOverflow()->format('Y-m');
        $deja = RapportEnvoi::query()->where('mois', $mois)->where('automatique', true)
            ->where('statut', '!=', RapportEnvoi::ECHEC)->exists();

        return $deja ? null : $this->planifier($mois, true);
    }

    public function planifier(string $mois, bool $automatique = false): RapportEnvoi
    {
        $envoi = RapportEnvoi::query()->create([
            'mois' => $mois, 'automatique' => $automatique, 'destinataires' => self::destinataires(), 'demande_par' => auth()->id(),
        ]);
        EnvoyerRapportDirection::dispatch($envoi);

        return $envoi;
    }
}
