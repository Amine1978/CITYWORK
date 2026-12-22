<?php

namespace App\Services;

use App\Models\Centre;
use App\Support\Charte\NettoyeurSvg;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Logos du centre : fond clair (« logo ») et, facultatif, fond sombre (« logo_sombre »).
 * Fichiers sur le disque privé, servis par la route marque.logo ; intégrés en data URI
 * dans les PDF et en image dans les documents Word (formats matriciels seulement).
 */
final class Marque
{
    public const VARIANTES = ['logo', 'logo_sombre'];

    public const MIMES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/svg+xml' => 'svg'];

    private const DOSSIER = 'marque';

    public function __construct(private readonly NettoyeurSvg $nettoyeur) {}

    public function enregistrer(UploadedFile $fichier, string $variante): string
    {
        abort_unless(in_array($variante, self::VARIANTES, true), 404);
        $mime = $this->mime($fichier->getRealPath() ?: '');
        $extension = self::MIMES[$mime] ?? throw new RuntimeException(__('charte.errors.format'));

        $contenu = (string) file_get_contents($fichier->getRealPath() ?: '');
        if ($extension === 'svg') {
            $contenu = $this->nettoyeur->nettoyer($contenu) ?? throw new RuntimeException(__('charte.errors.svg'));
        } elseif (@getimagesizefromstring($contenu) === false) {
            throw new RuntimeException(__('charte.errors.format'));
        } elseif (in_array($extension, ['png', 'jpg'], true) && ($sansFond = $this->retirerFond($contenu)) !== null) {
            [$contenu, $extension] = [$sansFond, 'png'];
        }

        $centre = Centre::current();
        $chemin = self::DOSSIER.'/'.$variante.'-'.Str::random(12).'.'.$extension;
        Storage::disk('local')->put($chemin, $contenu);

        $ancien = $centre->{$variante};
        $centre->forceFill([$variante => $chemin])->save();
        if (is_string($ancien) && $ancien !== '') {
            Storage::disk('local')->delete($ancien);
        }

        return $chemin;
    }

    public function supprimer(string $variante): void
    {
        abort_unless(in_array($variante, self::VARIANTES, true), 404);
        $centre = Centre::current();
        $ancien = $centre->{$variante};
        $centre->forceFill([$variante => null])->save();
        if (is_string($ancien) && $ancien !== '') {
            Storage::disk('local')->delete($ancien);
        }
    }

    /**
     * Chemin du fichier sur le disque, ou null.
     */
    public function chemin(string $variante = 'logo'): ?string
    {
        $relatif = Centre::current()->{$variante} ?? null;
        if (! is_string($relatif) || $relatif === '' || ! Storage::disk('local')->exists($relatif)) {
            return null;
        }

        return Storage::disk('local')->path($relatif);
    }

    /**
     * URL publique (avec version, pour le cache navigateur), ou null sans logo.
     */
    public function url(string $variante = 'logo'): ?string
    {
        $relatif = Centre::current()->{$variante} ?? null;

        return is_string($relatif) && $relatif !== '' ? route('marque.logo', ['variante' => $variante, 'v' => substr(md5($relatif), 0, 10)]) : null;
    }

    /**
     * Data URI pour les PDF (DomPDF n'a pas accès au serveur web).
     */
    public function dataUri(string $variante = 'logo'): ?string
    {
        $chemin = $this->chemin($variante);
        if ($chemin === null) {
            return null;
        }

        return 'data:'.$this->mime($chemin).';base64,'.base64_encode((string) file_get_contents($chemin));
    }

    /**
     * Fichier utilisable par PhpWord (PNG ou JPEG), ou null.
     */
    public function cheminMatriciel(string $variante = 'logo'): ?string
    {
        $chemin = $this->chemin($variante);

        return $chemin !== null && in_array($this->mime($chemin), ['image/png', 'image/jpeg'], true) ? $chemin : null;
    }

    /**
     * Fond uni et clair (logo exporté sans transparence) : rendu transparent par remplissage
     * depuis les bords, pour que le logo se pose proprement sur n'importe quel fond.
     * Renvoie le PNG obtenu, ou null si l'image a déjà de la transparence ou un fond non uni.
     */
    public function retirerFond(string $contenu): ?string
    {
        $source = @imagecreatefromstring($contenu);
        if ($source === false) {
            return null;
        }
        $w = imagesx($source);
        $h = imagesy($source);
        if ($w * $h > 4_000_000) {
            return null;
        }
        $image = imagecreatetruecolor($w, $h);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopy($image, $source, 0, 0, 0, 0, $w, $h);

        // Bords : tous opaques, clairs et quasi identiques.
        $bords = [];
        for ($x = 0; $x < $w; $x++) {
            $bords[] = [$x, 0];
            $bords[] = [$x, $h - 1];
        }
        for ($y = 0; $y < $h; $y++) {
            $bords[] = [0, $y];
            $bords[] = [$w - 1, $y];
        }
        $ref = imagecolorat($image, 0, 0);
        $proche = fn (int $c) => (($c >> 24) & 0x7F) === 0
            && abs((($c >> 16) & 255) - (($ref >> 16) & 255)) <= 12
            && abs((($c >> 8) & 255) - (($ref >> 8) & 255)) <= 12
            && abs(($c & 255) - ($ref & 255)) <= 12;
        $clair = (($ref >> 16) & 255) + (($ref >> 8) & 255) + ($ref & 255) >= 3 * 225;
        $uniformes = count(array_filter($bords, fn ($p) => $proche(imagecolorat($image, $p[0], $p[1]))));
        if (! $clair || $uniformes < 0.97 * count($bords)) {
            return null;
        }

        // Remplissage depuis les bords (pile, sans récursion).
        $transparent = imagecolorallocatealpha($image, 255, 255, 255, 127);
        $vu = [];
        $pile = $bords;
        while ($pile !== []) {
            [$x, $y] = array_pop($pile);
            $cle = $y * $w + $x;
            if (isset($vu[$cle])) {
                continue;
            }
            $vu[$cle] = true;
            if (! $proche(imagecolorat($image, $x, $y))) {
                continue;
            }
            imagesetpixel($image, $x, $y, $transparent);
            foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) {
                $nx = $x + $dx;
                $ny = $y + $dy;
                if ($nx >= 0 && $ny >= 0 && $nx < $w && $ny < $h && ! isset($vu[$ny * $w + $nx])) {
                    $pile[] = [$nx, $ny];
                }
            }
        }

        ob_start();
        imagepng($image, null, 9);

        return (string) ob_get_clean();
    }

    public function mime(string $chemin): string
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($chemin);

        // finfo renvoie parfois text/xml ou image/svg pour un SVG.
        if (in_array($mime, ['text/xml', 'application/xml', 'image/svg', 'text/plain'], true) && str_contains((string) file_get_contents($chemin, length: 2048), '<svg')) {
            return 'image/svg+xml';
        }

        return $mime;
    }
}
