<?php

namespace App\Services\Direction;

use Carbon\CarbonImmutable;

/**
 * Période analysée : un mois (arrêté à aujourd'hui s'il est en cours) et l'étendue des
 * répartitions (le mois, le cumul depuis janvier ou 12 mois glissants). La période de
 * comparaison est la même, un an plus tôt, arrêtée au même jour.
 */
final class PeriodeDirection
{
    public const VUES = ['mois', 'annee', '12mois'];

    private function __construct(
        public readonly CarbonImmutable $mois,
        public readonly CarbonImmutable $au,
        public readonly string $vue,
        public readonly CarbonImmutable $aujourdhui,
    ) {}

    /**
     * @param  string|null  $mois  AAAA-MM ; invalide ou à venir : mois en cours
     */
    public static function pour(?string $mois = null, string $vue = 'annee', ?CarbonImmutable $aujourdhui = null): self
    {
        $aujourdhui = ($aujourdhui ?? CarbonImmutable::today())->startOfDay();
        $courant = $aujourdhui->startOfMonth();
        $debut = $mois !== null && preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $mois) === 1
            ? CarbonImmutable::parse($mois.'-01')->startOfDay()
            : $courant;
        $debut = $debut->min($courant);

        return new self($debut, $debut->endOfMonth()->startOfDay()->min($aujourdhui), in_array($vue, self::VUES, true) ? $vue : 'annee', $aujourdhui);
    }

    public function cle(): string
    {
        return $this->mois->format('Y-m');
    }

    public function enCours(): bool
    {
        return $this->mois->equalTo($this->aujourdhui->startOfMonth());
    }

    /** Début de l'étendue choisie. */
    public function du(): CarbonImmutable
    {
        return match ($this->vue) {
            'mois' => $this->mois,
            '12mois' => $this->mois->subMonthsNoOverflow(11),
            default => $this->mois->startOfYear(),
        };
    }

    /** Nombre de mois de l'étendue. */
    public function nombreMois(): int
    {
        return match ($this->vue) {
            'mois' => 1,
            '12mois' => 12,
            default => $this->mois->month,
        };
    }

    /** Même date un an plus tôt ; une fin de mois reste une fin de mois. */
    public static function unAnAvant(CarbonImmutable $date): CarbonImmutable
    {
        $avant = $date->subYearNoOverflow();

        return $date->isSameDay($date->endOfMonth()) ? $avant->endOfMonth()->startOfDay() : $avant;
    }

    public function moisLabel(): string
    {
        return ucfirst($this->mois->translatedFormat('F Y'));
    }

    public function vueLabel(): string
    {
        return match ($this->vue) {
            'mois' => $this->moisLabel(),
            '12mois' => __('direction.vues.12mois_detail', ['mois' => mb_strtolower($this->moisLabel())]),
            default => $this->mois->month === 1 ? $this->moisLabel()
                : __('direction.vues.annee_detail', ['mois' => mb_strtolower($this->moisLabel())]),
        };
    }
}
