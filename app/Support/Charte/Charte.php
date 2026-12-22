<?php

namespace App\Support\Charte;

use App\Models\Centre;
use Illuminate\Support\Facades\Cache;

/**
 * Charte graphique du centre : trois couleurs (primaire, secondaire, accent) d'où sont
 * générées les nuances 50 à 950 des familles Tailwind primary, night et amber.
 *
 * Les nuances reprennent la luminosité (OKLCH) des échelles d'origine, ce qui conserve
 * les contrastes du design ; seules la teinte et la saturation viennent de la couleur de
 * marque, posée telle quelle sur la nuance de luminosité la plus proche.
 */
final class Charte
{
    public const ORIGINE = ['primaire' => '#0E7C7B', 'secondaire' => '#1F3A5F', 'accent' => '#F5A524'];

    public const ROLES = ['primaire' => 'primary', 'secondaire' => 'night', 'accent' => 'accent'];

    public const NUANCES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    /**
     * Luminosité cible et chroma relative (par rapport à la nuance d'ancrage) de chaque
     * famille, mesurées sur les échelles d'origine.
     *
     * @var array<string, array{ancre: int, l: list<float>, c: list<float>}>
     */
    private const ECHELLES = [
        'primary' => ['ancre' => 600, 'l' => [.977, .937, .874, .792, .696, .609, .532, .454, .390, .338, .242], 'c' => [.14, .34, .65, .98, 1.15, 1.11, 1.0, .84, .68, .55, .42]],
        'night' => ['ancre' => 700, 'l' => [.971, .931, .867, .771, .650, .551, .470, .347, .312, .275, .208], 'c' => [.10, .21, .40, .67, 1.01, 1.16, 1.08, 1.0, .86, .68, .48]],
        'accent' => ['ancre' => 400, 'l' => [.981, .948, .895, .839, .782, .703, .602, .505, .435, .381, .258], 'c' => [.12, .33, .66, .92, 1.0, 1.0, .96, .88, .75, .62, .44]],
    ];

    /** Encre (texte) et fond sombre utilisés pour les contrôles de contraste. */
    private const ENCRE = '#16252B';

    private const FOND_SOMBRE = '#0D1A1D';

    /**
     * @return array{primaire: string, secondaire: string, accent: string}
     */
    public static function couleurs(?Centre $centre = null): array
    {
        $charte = ($centre ?? Centre::current())->charte;
        if (! is_array($charte)) {
            return self::ORIGINE;
        }
        $resultat = self::ORIGINE;
        foreach (array_keys(self::ORIGINE) as $role) {
            $resultat[$role] = Couleur::normaliser((string) ($charte[$role] ?? '')) ?? self::ORIGINE[$role];
        }

        return $resultat;
    }

    public static function estPersonnalisee(?Centre $centre = null): bool
    {
        return self::couleurs($centre) !== self::ORIGINE;
    }

    /**
     * Les onze nuances d'une famille, à partir de la couleur de marque.
     *
     * @return array<int, string> nuance => hex
     */
    public static function nuances(string $hex, string $famille): array
    {
        $echelle = self::ECHELLES[$famille];
        [$lb, $cb, $hb] = Couleur::oklch($hex);
        $indexAncre = (int) array_search($echelle['ancre'], self::NUANCES, true);
        $ratioAncre = $echelle['c'][$indexAncre];

        $cibles = $echelle['l'];
        // Accent clair (fond des boutons d'accent, texte foncé dessus) : la couleur de marque
        // devient la nuance d'ancrage et l'échelle est recalée autour d'elle.
        if ($famille === 'accent' && $lb >= 0.7) {
            $la = $cibles[$indexAncre];
            foreach ($cibles as $i => $l) {
                $cibles[$i] = $i < $indexAncre
                    ? $lb + ($l - $la) * (1 - $lb) / (1 - $la)
                    : $lb * $l / $la;
            }
        }

        // Nuance de luminosité la plus proche : la couleur de marque y est posée telle quelle.
        $proche = null;
        $ecart = 0.05;
        foreach ($cibles as $i => $l) {
            if (abs($l - $lb) <= $ecart) {
                $ecart = abs($l - $lb);
                $proche = $i;
            }
        }

        $resultat = [];
        foreach (self::NUANCES as $i => $nuance) {
            $resultat[$nuance] = $i === $proche
                ? (string) Couleur::normaliser($hex)
                : Couleur::depuisOklch($cibles[$i], $cb * $echelle['c'][$i] / $ratioAncre, $hb);
        }

        return $resultat;
    }

    /**
     * @param  array{primaire: string, secondaire: string, accent: string}  $couleurs
     * @return array<string, array<int, string>> famille => nuances
     */
    public static function palette(array $couleurs): array
    {
        $palette = [];
        foreach (self::ROLES as $role => $famille) {
            $palette[$famille] = self::nuances($couleurs[$role], $famille);
        }

        return $palette;
    }

    /**
     * Contrôles d'accessibilité (WCAG AA, 4,5:1 pour le texte courant).
     *
     * @param  array{primaire: string, secondaire: string, accent: string}  $couleurs
     * @return list<array{cle: string, ratio: float, ok: bool}>
     */
    public static function controles(array $couleurs): array
    {
        $p = self::palette($couleurs);
        $tests = [
            'boutons' => [$p['primary'][600], '#FFFFFF'],
            'liens' => [$p['primary'][700], '#FFFFFF'],
            'menu' => [$p['primary'][800], '#FFFFFF'],
            'secondaire' => [$p['night'][700], '#FFFFFF'],
            'accent' => [$p['accent'][400], self::ENCRE],
            'sombre' => [$p['primary'][300], self::FOND_SOMBRE],
        ];

        $resultat = [];
        foreach ($tests as $cle => [$a, $b]) {
            $ratio = round(Couleur::contraste($a, $b), 2);
            $resultat[] = ['cle' => $cle, 'ratio' => $ratio, 'ok' => $ratio >= 4.5];
        }

        return $resultat;
    }

    /**
     * Variables CSS qui remplacent celles du thème (vide pour la charte d'origine).
     */
    public static function css(?Centre $centre = null): string
    {
        $couleurs = self::couleurs($centre);
        if ($couleurs === self::ORIGINE) {
            return '';
        }

        return Cache::rememberForever('charte.css.'.md5((string) json_encode($couleurs)), function () use ($couleurs) {
            $lignes = [];
            foreach (self::palette($couleurs) as $famille => $nuances) {
                foreach ($nuances as $nuance => $hex) {
                    $lignes[] = "--color-{$famille}-{$nuance}:{$hex}";
                }
            }

            return ':root{'.implode(';', $lignes).'}';
        });
    }

    /**
     * Couleurs des documents (facture, devis, avoir, contrat, attestation), en hex sans
     * dièse pour PhpWord comme pour le CSS. Charte d'origine : valeurs historiques exactes.
     *
     * @return array{secondaire: string, primaire: string, pastel: string, fonce: string, fond: string}
     */
    public static function documents(?Centre $centre = null): array
    {
        $couleurs = self::couleurs($centre);
        if ($couleurs === self::ORIGINE) {
            return ['secondaire' => '1F3A5F', 'primaire' => '0E7C7B', 'pastel' => 'D9EFEE', 'fonce' => '0B4F4E', 'fond' => 'F4F9F9'];
        }
        $p = self::palette($couleurs);

        return [
            'secondaire' => ltrim($p['night'][700], '#'),
            'primaire' => ltrim($p['primary'][600], '#'),
            'pastel' => ltrim($p['primary'][100], '#'),
            'fonce' => ltrim($p['primary'][800], '#'),
            'fond' => ltrim($p['primary'][50], '#'),
        ];
    }

    /**
     * Couleur principale d'affichage (barre du navigateur mobile, documents).
     */
    public static function principale(?Centre $centre = null): string
    {
        $couleurs = self::couleurs($centre);

        return $couleurs === self::ORIGINE ? '#0E7C7B' : self::nuances($couleurs['primaire'], 'primary')[600];
    }
}
