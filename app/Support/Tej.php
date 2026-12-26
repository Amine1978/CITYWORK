<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Codification TEJ des retenues à la source : natures d'opération, taux et écriture des textes.
 */
final class Tej
{
    /** Hors fichier : non-résident ou devise, à déclarer directement sur la plateforme. */
    public const HORS_FICHIER = 'HORS';

    public static function connu(?string $code): bool
    {
        return $code === self::HORS_FICHIER || config('tej.codes.'.$code) !== null;
    }

    /**
     * Codes par groupe, pour une liste déroulante.
     *
     * @return array<string, array<string, string>>
     */
    public static function groupes(): array
    {
        $groupes = [];
        foreach ((array) config('tej.codes') as $code => $c) {
            $groupes[__('tej.groupes.'.$c['groupe'])][$code] = __('tej.codes.'.$code).' ('.self::pourcent($c['taux']).($c['base'] === RetenueSource::TVA ? ' '.__('tej.sur_tva') : '').')';
        }
        $groupes[__('tej.groupes.hors')][self::HORS_FICHIER] = __('tej.codes.HORS');

        return $groupes;
    }

    /**
     * Taux légal du code.
     *
     * @return array{base: string, taux: int}|null
     */
    public static function taux(?string $code): ?array
    {
        $c = config('tej.codes.'.$code);

        return $c === null ? null : ['base' => $c['base'], 'taux' => $c['taux']];
    }

    /**
     * Taux proposés : ceux de la fiche du centre et les taux légaux des codes.
     *
     * @return array<string, string> « base:taux » => libellé
     */
    public static function options(): array
    {
        $options = RetenueSource::options();
        foreach ((array) config('tej.codes') as $c) {
            $options[$c['base'].':'.$c['taux']] ??= RetenueSource::libelle($c['taux'], $c['base']);
        }
        uksort($options, function (string $a, string $b) {
            [$ba, $ta] = explode(':', $a);
            [$bb, $tb] = explode(':', $b);

            return [$ba, (int) $ta] <=> [$bb, (int) $tb];
        });

        return $options;
    }

    public static function pourcent(int $taux): string
    {
        return str_replace('.', ',', self::decimal($taux)).' %';
    }

    /** 150 → « 1.5 » ; 1000 → « 10 ». */
    public static function decimal(int $taux): string
    {
        $decimales = rtrim(str_pad((string) ($taux % 100), 2, '0', STR_PAD_LEFT), '0');

        return intdiv($taux, 100).($decimales !== '' ? '.'.$decimales : '');
    }

    /** Texte accepté par la plateforme : sans accent, caractère spécial, ni double tiret. */
    public static function texte(?string $valeur): string
    {
        $t = str_replace('&', ' et ', Str::ascii((string) $valeur));
        $t = (string) preg_replace('/[^A-Za-z0-9 .,()\/+:_-]+/', ' ', $t);
        $t = (string) preg_replace(['/-{2,}/', '/\/{2,}/', '/\s+/'], ['-', '/', ' '], $t);

        return trim($t);
    }
}
