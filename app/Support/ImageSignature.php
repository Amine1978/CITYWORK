<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Image de signature (tracée dans le navigateur ou téléversée) : décodée, contrôlée et
 * réencodée en PNG transparent par GD. Rien de ce que le navigateur envoie n'est stocké tel quel.
 */
final class ImageSignature
{
    public const TAILLE_MAX = 400_000; // octets

    /**
     * @throws InvalidArgumentException image illisible, trop lourde ou vide
     */
    public static function depuisDataUri(string $dataUri): string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUri, $m)) {
            throw new InvalidArgumentException(__('signatures.errors.image'));
        }
        $binaire = base64_decode($m[1], true);
        if ($binaire === false) {
            throw new InvalidArgumentException(__('signatures.errors.image'));
        }

        return self::normaliser($binaire);
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function normaliser(string $binaire, bool $blanchirFond = false): string
    {
        if (strlen($binaire) > self::TAILLE_MAX * 4) {
            throw new InvalidArgumentException(__('signatures.errors.image'));
        }
        $info = @getimagesizefromstring($binaire);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) || $info[0] > 2400 || $info[1] > 1200 || $info[0] < 40 || $info[1] < 20) {
            throw new InvalidArgumentException(__('signatures.errors.image'));
        }
        $source = @imagecreatefromstring($binaire);
        if ($source === false) {
            throw new InvalidArgumentException(__('signatures.errors.image'));
        }

        // Réduction éventuelle à 900 px de large.
        $largeur = imagesx($source);
        $hauteur = imagesy($source);
        $l = min(900, $largeur);
        $h = (int) max(1, round($hauteur * $l / $largeur));
        $image = imagecreatetruecolor($l, $h);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 255, 255, 255, 127));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $l, $h, $largeur, $hauteur);
        imagedestroy($source);
        if ($blanchirFond) {
            self::fondTransparent($image);
        }

        if (self::pixelsEncres($image) < 40) {
            imagedestroy($image);
            throw new InvalidArgumentException(__('signatures.errors.empty'));
        }

        ob_start();
        imagepng($image, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        if (strlen($png) > self::TAILLE_MAX) {
            throw new InvalidArgumentException(__('signatures.errors.image'));
        }

        return $png;
    }

    /**
     * Pixels visibles et foncés (traits) sur un échantillonnage de l'image.
     */
    private static function pixelsEncres(\GdImage $image): int
    {
        $n = 0;
        $l = imagesx($image);
        $h = imagesy($image);
        for ($y = 0; $y < $h; $y += 2) {
            for ($x = 0; $x < $l; $x += 2) {
                $c = imagecolorat($image, $x, $y);
                $alpha = ($c >> 24) & 0x7F;
                $lum = (($c >> 16) & 0xFF) + (($c >> 8) & 0xFF) + ($c & 0xFF);
                if ($alpha < 100 && $lum < 600) {
                    $n++;
                }
            }
        }

        return $n;
    }

    /**
     * Image téléversée (scan, photo) : les pixels presque blancs deviennent transparents.
     */
    private static function fondTransparent(\GdImage $image): void
    {
        $transparent = (int) imagecolorallocatealpha($image, 255, 255, 255, 127);
        $l = imagesx($image);
        $h = imagesy($image);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $l; $x++) {
                $c = imagecolorat($image, $x, $y);
                if ((($c >> 16) & 0xFF) + (($c >> 8) & 0xFF) + ($c & 0xFF) >= 3 * 220) {
                    imagesetpixel($image, $x, $y, $transparent);
                }
            }
        }
    }

    public static function dataUri(string $png): string
    {
        return 'data:image/png;base64,'.base64_encode($png);
    }
}
