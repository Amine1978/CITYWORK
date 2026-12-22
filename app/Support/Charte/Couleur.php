<?php

namespace App\Support\Charte;

/**
 * Outils de couleur : conversions sRGB <-> OKLCH (pour des nuances perceptuellement
 * régulières), contraste WCAG 2.x et distance entre couleurs.
 */
final class Couleur
{
    public static function normaliser(string $hex): ?string
    {
        $hex = ltrim(trim($hex), '#');
        if (preg_match('/^[0-9a-fA-F]{3}$/', $hex)) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return preg_match('/^[0-9a-fA-F]{6}$/', $hex) ? '#'.strtoupper($hex) : null;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    public static function rgb(string $hex): array
    {
        $hex = ltrim((string) self::normaliser($hex), '#');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    public static function hex(int $r, int $g, int $b): string
    {
        return sprintf('#%02X%02X%02X', max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
    }

    /**
     * @return array{0: float, 1: float, 2: float} L (0–1), C, h (degrés)
     */
    public static function oklch(string $hex): array
    {
        [$r, $g, $b] = array_map(fn (int $v) => self::lineaire($v / 255), self::rgb($hex));

        $l = 0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b;
        $m = 0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b;
        $s = 0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b;
        [$l, $m, $s] = [self::cbrt($l), self::cbrt($m), self::cbrt($s)];

        $L = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
        $A = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $B = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        $h = rad2deg(atan2($B, $A));

        return [$L, sqrt($A * $A + $B * $B), $h < 0 ? $h + 360 : $h];
    }

    /**
     * Couleur OKLCH vers hex ; la chroma est réduite jusqu'à entrer dans le gamut sRGB.
     */
    public static function depuisOklch(float $L, float $C, float $h): string
    {
        for ($i = 0; $i < 40; $i++) {
            $rgb = self::versRgb($L, $C, $h);
            if ($rgb !== null) {
                return self::hex(...$rgb);
            }
            $C *= 0.92;
        }

        return self::hex(...(self::versRgb($L, 0.0, $h) ?? [0, 0, 0]));
    }

    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(fn (int $v) => self::lineaire($v / 255), self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /**
     * Rapport de contraste WCAG 2.x (1 à 21).
     */
    public static function contraste(string $a, string $b): float
    {
        [$x, $y] = [self::luminance($a), self::luminance($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /**
     * Distance perceptuelle approximative (OKLab euclidienne).
     */
    public static function distance(string $a, string $b): float
    {
        [$l1, $c1, $h1] = self::oklch($a);
        [$l2, $c2, $h2] = self::oklch($b);
        $a1 = $c1 * cos(deg2rad($h1));
        $b1 = $c1 * sin(deg2rad($h1));
        $a2 = $c2 * cos(deg2rad($h2));
        $b2 = $c2 * sin(deg2rad($h2));

        return sqrt(($l1 - $l2) ** 2 + ($a1 - $a2) ** 2 + ($b1 - $b2) ** 2);
    }

    /**
     * @return array{0: int, 1: int, 2: int}|null null si hors gamut
     */
    private static function versRgb(float $L, float $C, float $h): ?array
    {
        $A = $C * cos(deg2rad($h));
        $B = $C * sin(deg2rad($h));
        $l = ($L + 0.3963377774 * $A + 0.2158037573 * $B) ** 3;
        $m = ($L - 0.1055613458 * $A - 0.0638541728 * $B) ** 3;
        $s = ($L - 0.0894841775 * $A - 1.2914855480 * $B) ** 3;

        $rgb = [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
        foreach ($rgb as $v) {
            if ($v < -0.001 || $v > 1.001) {
                return null;
            }
        }

        return array_map(fn (float $v) => (int) round(self::gamma(max(0.0, min(1.0, $v))) * 255), $rgb);
    }

    private static function lineaire(float $v): float
    {
        return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }

    private static function gamma(float $v): float
    {
        return $v <= 0.0031308 ? 12.92 * $v : 1.055 * ($v ** (1 / 2.4)) - 0.055;
    }

    private static function cbrt(float $v): float
    {
        return $v < 0 ? -((-$v) ** (1 / 3)) : $v ** (1 / 3);
    }
}
