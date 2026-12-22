<?php

namespace App\Support;

/**
 * Textes modifiables des modèles de documents (contrat, attestation), en balisage léger :
 *
 *   {champ}                        valeur du champ (échappée)
 *   [si champ]…[/si]               texte gardé si le champ est renseigné
 *   [si champ]…[sinon]…[/si]       alternative (conditions imbriquables)
 *   **gras**   *italique*          mise en forme
 *   - élément                      liste à puces (lignes qui commencent par « - »)
 *   ligne vide                     nouveau paragraphe
 *
 * Le texte saisi est toujours échappé : seul le balisage ci-dessus produit du HTML
 * (p, br, strong, em, ul, li), repris tel quel dans le PDF et le fichier Word.
 */
final class Gabarit
{
    private const CONDITION = '/\[si (\w+)\]((?:(?!\[si \w+\]).)*?)\[\/si\]/su';

    /**
     * Texte en HTML, champs et conditions résolus.
     *
     * @param  array<string, string|int|null>  $valeurs
     */
    public static function html(string $texte, array $valeurs): string
    {
        $texte = self::resoudre(self::normaliser($texte), $valeurs);

        $blocs = preg_split('/\n\s*\n/u', trim($texte)) ?: [];
        $html = [];
        foreach ($blocs as $bloc) {
            $lignes = array_values(array_filter(array_map('trim', explode("\n", $bloc)), fn (string $l) => $l !== ''));
            if ($lignes === []) {
                continue;
            }
            if (count(array_filter($lignes, fn (string $l) => str_starts_with($l, '- '))) === count($lignes)) {
                $html[] = '<ul>'.implode('', array_map(fn (string $l) => '<li>'.self::enLigne(substr($l, 2), $valeurs).'</li>', $lignes)).'</ul>';
            } else {
                $html[] = '<p>'.implode('<br>', array_map(fn (string $l) => self::enLigne($l, $valeurs), $lignes)).'</p>';
            }
        }

        return implode("\n", $html);
    }

    /**
     * Texte brut sur une ligne (titres) : champs et conditions résolus, sans mise en forme.
     *
     * @param  array<string, string|int|null>  $valeurs
     */
    public static function texte(string $texte, array $valeurs): string
    {
        $texte = self::resoudre(self::normaliser($texte), $valeurs);
        $texte = (string) preg_replace('/\*\*(.+?)\*\*|\*(.+?)\*/u', '$1$2', $texte);
        $texte = (string) preg_replace_callback('/\{(\w+)\}/u', fn (array $m) => array_key_exists($m[1], $valeurs) ? (string) $valeurs[$m[1]] : $m[0], $texte);

        return trim((string) preg_replace('/\s+/u', ' ', $texte));
    }

    /**
     * Erreurs de syntaxe : champs inconnus, conditions mal fermées, gras ou italique non refermé.
     *
     * @param  list<string>  $champs
     * @return list<string>
     */
    public static function erreurs(string $texte, array $champs): array
    {
        $texte = self::normaliser($texte);
        $erreurs = [];

        preg_match_all('/\{(\w+)\}/u', $texte, $m);
        foreach (array_unique(array_diff($m[1], $champs)) as $inconnu) {
            $erreurs[] = __('modeles.errors.unknown_field', ['champ' => '{'.$inconnu.'}']);
        }
        preg_match_all('/\[si (\w+)\]/u', $texte, $m);
        foreach (array_unique(array_diff($m[1], $champs)) as $inconnu) {
            $erreurs[] = __('modeles.errors.unknown_condition', ['champ' => $inconnu]);
        }
        if (substr_count($texte, '{') + substr_count($texte, '}') > 2 * preg_match_all('/\{\w+\}/u', $texte)) {
            $erreurs[] = __('modeles.errors.brace');
        }

        // Ouvertures et fermetures dans le bon ordre ; [sinon] seulement dans une condition, une fois.
        $profondeur = 0;
        $sinon = [];
        preg_match_all('/\[(si \w+|sinon|\/si)\]|\[(si|sinon|\/si)[^\]]*\]?/u', $texte, $balises, PREG_SET_ORDER);
        foreach ($balises as $b) {
            $balise = $b[1] !== '' ? $b[1] : null;
            if ($balise === null) {
                $erreurs[] = __('modeles.errors.malformed', ['balise' => $b[0]]);

                continue;
            }
            if (str_starts_with($balise, 'si ')) {
                $profondeur++;
                $sinon[$profondeur] = false;
            } elseif ($balise === 'sinon') {
                if ($profondeur === 0 || $sinon[$profondeur]) {
                    $erreurs[] = __('modeles.errors.stray_else');
                } else {
                    $sinon[$profondeur] = true;
                }
            } elseif ($profondeur === 0) {
                $erreurs[] = __('modeles.errors.stray_end');
            } else {
                $profondeur--;
            }
        }
        if ($profondeur > 0) {
            $erreurs[] = trans_choice('modeles.errors.unclosed', $profondeur, ['count' => $profondeur]);
        }

        if (substr_count($texte, '**') % 2 === 1) {
            $erreurs[] = __('modeles.errors.bold');
        } elseif (substr_count(str_replace('**', '', $texte), '*') % 2 === 1) {
            $erreurs[] = __('modeles.errors.italic');
        }

        return array_values(array_unique($erreurs));
    }

    /**
     * Fins de ligne Windows ramenées à \n.
     */
    private static function normaliser(string $texte): string
    {
        return str_replace(["\r\n", "\r"], "\n", $texte);
    }

    /**
     * Conditions résolues de l'intérieur vers l'extérieur.
     *
     * @param  array<string, string|int|null>  $valeurs
     */
    private static function resoudre(string $texte, array $valeurs): string
    {
        $garde = 0;
        do {
            $avant = $texte;
            $texte = (string) preg_replace_callback(self::CONDITION, function (array $m) use ($valeurs) {
                [$alors, $sinon] = array_pad(explode('[sinon]', $m[2], 2), 2, '');

                return self::renseigne($valeurs[$m[1]] ?? null) ? $alors : $sinon;
            }, $texte);
        } while ($texte !== $avant && ++$garde < 50);

        return $texte;
    }

    private static function renseigne(string|int|null $valeur): bool
    {
        return $valeur !== null && $valeur !== '' && $valeur !== 0 && $valeur !== '0';
    }

    /**
     * Une ligne : échappement, champs, gras et italique.
     *
     * @param  array<string, string|int|null>  $valeurs
     */
    private static function enLigne(string $ligne, array $valeurs): string
    {
        $html = e($ligne);
        $html = (string) preg_replace_callback('/\{(\w+)\}/u', fn (array $m) => array_key_exists($m[1], $valeurs) ? e((string) $valeurs[$m[1]]) : $m[0], $html);
        $html = (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $html);

        return (string) preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/u', '<em>$1</em>', $html);
    }
}
