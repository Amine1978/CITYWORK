<?php

namespace App\Support;

/**
 * Comparaison de deux textes pour l'historique des modèles : alignement des lignes (plus longue
 * sous-suite commune), puis des mots dans les lignes modifiées. Résultat en HTML échappé :
 * <del> pour le texte retiré, <ins> pour le texte ajouté, une ligne par <p>.
 */
final class DiffTexte
{
    /**
     * @param  int|null  $contexte  lignes inchangées gardées autour des modifications (null : toutes)
     */
    public static function html(string $ancien, string $nouveau, ?int $contexte = null): string
    {
        $a = explode("\n", str_replace("\r\n", "\n", $ancien));
        $b = explode("\n", str_replace("\r\n", "\n", $nouveau));
        /** @var list<array{0: bool, 1: string}> $lignes [modifiée, html] */
        $lignes = [];
        $retirees = [];
        $ajoutees = [];

        foreach (self::operations($a, $b) as [$op, $ligne]) {
            if ($op === '=') {
                foreach (self::blocModifie($retirees, $ajoutees) as $l) {
                    $lignes[] = [true, $l];
                }
                $lignes[] = [false, e($ligne)];
                $retirees = [];
                $ajoutees = [];
            } elseif ($op === '-') {
                $retirees[] = $ligne;
            } else {
                $ajoutees[] = $ligne;
            }
        }
        foreach (self::blocModifie($retirees, $ajoutees) as $l) {
            $lignes[] = [true, $l];
        }

        $html = '';
        $ellipse = false;
        foreach ($lignes as $i => [$modifiee, $l]) {
            $proche = $contexte === null || $modifiee;
            for ($d = 1; ! $proche && $d <= $contexte; $d++) {
                $proche = ($lignes[$i - $d][0] ?? false) || ($lignes[$i + $d][0] ?? false);
            }
            if ($proche) {
                $html .= '<p>'.($l === '' ? '&nbsp;' : $l).'</p>';
                $ellipse = false;
            } elseif (! $ellipse) {
                $html .= '<p class="diff-ellipse" aria-hidden="true">…</p>';
                $ellipse = true;
            }
        }

        return $html;
    }

    /**
     * Lignes modifiées deux à deux : différence mot à mot ; le reste en bloc.
     *
     * @param  list<string>  $retirees
     * @param  list<string>  $ajoutees
     * @return list<string>
     */
    private static function blocModifie(array $retirees, array $ajoutees): array
    {
        $lignes = [];
        $paires = min(count($retirees), count($ajoutees));
        for ($i = 0; $i < $paires; $i++) {
            $lignes[] = self::mots($retirees[$i], $ajoutees[$i]);
        }
        foreach (array_slice($retirees, $paires) as $l) {
            $lignes[] = $l === '' ? '' : '<del>'.e($l).'</del>';
        }
        foreach (array_slice($ajoutees, $paires) as $l) {
            $lignes[] = $l === '' ? '' : '<ins>'.e($l).'</ins>';
        }

        return $lignes;
    }

    public static function identiques(string $ancien, string $nouveau): bool
    {
        return trim(str_replace("\r\n", "\n", $ancien)) === trim(str_replace("\r\n", "\n", $nouveau));
    }

    private static function mots(string $ancien, string $nouveau): string
    {
        // Mots suivis de leur espace : les différences restent lisibles (« d’un » → « de deux »).
        $a = preg_split('/(?<=\s)(?=\S)/u', $ancien, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $b = preg_split('/(?<=\s)(?=\S)/u', $nouveau, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $html = '';
        $retire = '';
        $ajoute = '';
        foreach (self::operations($a, $b) as [$op, $mot]) {
            if ($op === '=') {
                $html .= self::marques($retire, $ajoute).e($mot);
                $retire = '';
                $ajoute = '';
            } elseif ($op === '-') {
                $retire .= $mot;
            } else {
                $ajoute .= $mot;
            }
        }

        return $html.self::marques($retire, $ajoute);
    }

    private static function marques(string $retire, string $ajoute): string
    {
        return ($retire !== '' ? '<del>'.e($retire).'</del>' : '').($ajoute !== '' ? '<ins>'.e($ajoute).'</ins>' : '');
    }

    /**
     * Opérations d'édition (=, -, +) entre deux suites, par plus longue sous-suite commune.
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<array{0: string, 1: string}>
     */
    private static function operations(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        // Préfixe et suffixe communs retirés : la table reste petite.
        $debut = 0;
        while ($debut < $n && $debut < $m && $a[$debut] === $b[$debut]) {
            $debut++;
        }
        $fin = 0;
        while ($fin < $n - $debut && $fin < $m - $debut && $a[$n - 1 - $fin] === $b[$m - 1 - $fin]) {
            $fin++;
        }
        $x = array_slice($a, $debut, $n - $debut - $fin);
        $y = array_slice($b, $debut, $m - $debut - $fin);
        $p = count($x);
        $q = count($y);

        $lcs = array_fill(0, $p + 1, array_fill(0, $q + 1, 0));
        for ($i = $p - 1; $i >= 0; $i--) {
            for ($j = $q - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $x[$i] === $y[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $ops = array_map(fn (string $v) => ['=', $v], array_slice($a, 0, $debut));
        $i = 0;
        $j = 0;
        while ($i < $p && $j < $q) {
            if ($x[$i] === $y[$j]) {
                $ops[] = ['=', $x[$i++]];
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $ops[] = ['-', $x[$i++]];
            } else {
                $ops[] = ['+', $y[$j++]];
            }
        }
        while ($i < $p) {
            $ops[] = ['-', $x[$i++]];
        }
        while ($j < $q) {
            $ops[] = ['+', $y[$j++]];
        }

        return [...$ops, ...array_map(fn (string $v) => ['=', $v], array_slice($a, $n - $fin))];
    }
}
