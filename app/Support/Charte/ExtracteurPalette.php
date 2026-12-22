<?php

namespace App\Support\Charte;

/**
 * Propose une charte à partir d'un logo (PNG, JPEG, WebP ou SVG).
 *
 * Couleurs comptées en ignorant transparence, fond blanc et gris, regroupées par
 * proximité, puis réparties ainsi :
 * - primaire : la couleur saturée la plus présente ;
 * - accent : une couleur claire (fond des boutons d'accent), de la teinte la plus éloignée ;
 * - secondaire : une couleur foncée du logo, sinon un bleu nuit dérivé de la primaire.
 */
final class ExtracteurPalette
{
    /**
     * @return array{proposition: array{primaire: string, secondaire: string, accent: string}, couleurs: list<array{hex: string, part: float}>}|null
     */
    public function depuisFichier(string $chemin, string $mime): ?array
    {
        $comptes = $mime === 'image/svg+xml' ? $this->comptesSvg((string) file_get_contents($chemin)) : $this->comptesImage($chemin);

        return $comptes === [] ? null : $this->proposer($comptes);
    }

    /**
     * @param  array<string, int>  $comptes  hex => poids
     * @return array{proposition: array{primaire: string, secondaire: string, accent: string}, couleurs: list<array{hex: string, part: float}>}|null
     */
    public function proposer(array $comptes): ?array
    {
        $groupes = $this->regrouper($comptes);
        $total = array_sum(array_column($groupes, 'poids')) ?: 1;
        $saturees = array_values(array_filter($groupes, fn ($g) => Couleur::oklch($g['hex'])[1] >= 0.06));
        if ($saturees === []) {
            return null;
        }

        $primaire = $saturees[0]['hex'];
        [$lp, $cp, $hp] = Couleur::oklch($primaire);

        // Accent : couleur claire et saturée d'une autre teinte que la primaire (3 % du logo
        // au moins) ; la plus éloignée en teinte l'emporte. À défaut, l'ambre d'origine.
        $accent = Charte::ORIGINE['accent'];
        $meilleur = 40.0;
        foreach ($saturees as $g) {
            [$l, $c, $h] = Couleur::oklch($g['hex']);
            $ecartTeinte = 180 - abs(180 - abs($h - $hp));
            if ($l >= 0.7 && $c >= 0.08 && $g['poids'] / $total >= 0.03 && $ecartTeinte > $meilleur) {
                $meilleur = $ecartTeinte;
                $accent = $g['hex'];
            }
        }

        // Secondaire : couleur foncée du logo, sinon dérivée de la primaire (même teinte).
        $secondaire = null;
        foreach ($groupes as $g) {
            [$l] = Couleur::oklch($g['hex']);
            if ($l <= 0.42 && $l >= 0.15 && $g['poids'] / $total >= 0.03) {
                $secondaire = $g['hex'];
                break;
            }
        }
        $secondaire ??= Couleur::depuisOklch(0.347, min($cp, 0.12) * 0.75, $hp);

        return [
            'proposition' => ['primaire' => $primaire, 'secondaire' => $secondaire, 'accent' => $accent],
            'couleurs' => array_map(fn ($g) => ['hex' => $g['hex'], 'part' => round($g['poids'] / $total, 3)], array_slice($groupes, 0, 8)),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function comptesImage(string $chemin): array
    {
        $source = @imagecreatefromstring((string) file_get_contents($chemin));
        if ($source === false) {
            return [];
        }
        // Réduction à 120 px au plus : assez pour les couleurs, rapide sur un gros fichier.
        $echelle = min(1, 120 / max(imagesx($source), imagesy($source)));
        $w = max(1, (int) round(imagesx($source) * $echelle));
        $h = max(1, (int) round(imagesy($source) * $echelle));
        $image = imagecreatetruecolor($w, $h);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $w, $h, imagesx($source), imagesy($source));

        $comptes = [];
        for ($x = 0; $x < $w; $x++) {
            for ($y = 0; $y < $h; $y++) {
                $c = imagecolorat($image, $x, $y);
                if ((($c >> 24) & 0x7F) > 60) {
                    continue; // transparent
                }
                $hex = Couleur::hex(($c >> 16) & 0xF8, ($c >> 8) & 0xF8, $c & 0xF8);
                if ($this->estFond($hex)) {
                    continue;
                }
                $comptes[$hex] = ($comptes[$hex] ?? 0) + 1;
            }
        }

        return $comptes;
    }

    /**
     * @return array<string, int>
     */
    private function comptesSvg(string $svg): array
    {
        preg_match_all('/#([0-9a-f]{6}|[0-9a-f]{3})\b/i', $svg, $hex);
        preg_match_all('/rgb\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*\)/i', $svg, $rgb, PREG_SET_ORDER);

        $comptes = [];
        foreach ($hex[0] as $h) {
            $n = Couleur::normaliser($h);
            if ($n !== null && ! $this->estFond($n)) {
                $comptes[$n] = ($comptes[$n] ?? 0) + 1;
            }
        }
        foreach ($rgb as $m) {
            $n = Couleur::hex((int) $m[1], (int) $m[2], (int) $m[3]);
            if (! $this->estFond($n)) {
                $comptes[$n] = ($comptes[$n] ?? 0) + 1;
            }
        }

        return $comptes;
    }

    /**
     * Blanc, quasi-blanc et gris très clairs : fond, pas couleur de marque.
     */
    private function estFond(string $hex): bool
    {
        [$l, $c] = Couleur::oklch($hex);

        return $l >= 0.93 && $c < 0.04;
    }

    /**
     * Regroupe les couleurs proches (anticrénelage, dégradés) sous la plus fréquente.
     *
     * @param  array<string, int>  $comptes
     * @return list<array{hex: string, poids: int}>
     */
    private function regrouper(array $comptes): array
    {
        arsort($comptes);
        $groupes = [];
        foreach ($comptes as $hex => $poids) {
            foreach ($groupes as &$g) {
                if (Couleur::distance($g['hex'], (string) $hex) < 0.08) {
                    $g['poids'] += $poids;

                    continue 2;
                }
            }
            unset($g);
            $groupes[] = ['hex' => (string) $hex, 'poids' => $poids];
        }
        usort($groupes, fn ($a, $b) => $b['poids'] <=> $a['poids']);

        return $groupes;
    }
}
