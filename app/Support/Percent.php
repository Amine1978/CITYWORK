<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Pourcentages stockés en centièmes de pour cent (500 = 5 %, 250 = 2,5 %).
 */
final class Percent
{
    /**
     * « 5 », « 2,5 », « 2.75 % » → 500, 250, 275. Plus de 2 décimales est refusé.
     */
    public static function parse(string $value): int
    {
        $clean = str_replace(["\u{00A0}", "\u{202F}", ' ', '%'], '', trim($value));
        $clean = str_replace(',', '.', $clean);

        if (! preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $clean, $m)) {
            throw new InvalidArgumentException("Pourcentage invalide : « {$value} ».");
        }

        return ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    public static function tryParse(?string $value): ?int
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return self::parse($value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** 500 → « 5 », 250 → « 2,5 » (saisie). */
    public static function toInput(int $basisPoints): string
    {
        return rtrim(rtrim(number_format($basisPoints / 100, 2, ',', ''), '0'), ',');
    }

    /** 500 → « 5 % » (affichage, espace insécable). */
    public static function format(int $basisPoints): string
    {
        return self::toInput($basisPoints)."\u{00A0}%";
    }
}
