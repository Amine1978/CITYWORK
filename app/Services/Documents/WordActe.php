<?php

namespace App\Services\Documents;

use App\Services\Marque;
use App\Support\Charte\Charte;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\Shared\Html;

/**
 * Construit le .docx d'un acte (contrat, attestation) à partir du HTML rendu par son
 * modèle Blade : le texte n'est écrit qu'une fois, dans resources/views/documents/actes.
 * Les classes CSS du modèle sont traduites en styles en ligne que PhpWord sait lire.
 */
final class WordActe
{
    /** @var array<string, string> */
    private const STYLES = [
        'acte-head' => 'width: 100%',
        'acte-brand' => 'color: #0E7C7B; font-weight: bold; font-size: 15pt',
        'acte-muted' => 'color: #5B6B72; font-size: 8.5pt',
        'acte-ref' => 'text-align: right; color: #5B6B72; font-size: 8.5pt',
        'acte-subtitle' => 'text-align: center; color: #5B6B72',
        'acte-entre' => 'font-weight: bold',
        'acte-fait' => 'text-align: left',
        'acte-parties' => 'width: 100%',
        'acte-sign' => 'width: 100%',
        'acte-cachet' => 'width: 55%',
    ];

    /** Bordures des cellules, selon la classe du tableau parent. */
    private const CELLULES = [
        'acte-parties' => 'border: 1px #E3E8EA solid',
        'acte-sign' => 'border: 1px #9AA8AE dashed; height: 2.6cm',
        'acte-cachet' => 'border: 1px #9AA8AE dashed; height: 3cm',
    ];

    public function construire(string $html, string $titre, string $auteur): PhpWord
    {
        $couleurs = Charte::documents();
        $word = new PhpWord;
        $word->setDefaultFontName('Arial');
        $word->setDefaultFontSize(10);
        $word->setDefaultParagraphStyle(['spaceAfter' => 100, 'alignment' => 'both', 'lineHeight' => 1.15]);
        $word->addTitleStyle(1, ['bold' => true, 'size' => 16, 'color' => $couleurs['secondaire']], ['alignment' => 'center', 'spaceBefore' => 360, 'spaceAfter' => 80]);
        $word->addTitleStyle(2, ['bold' => true, 'size' => 11, 'color' => $couleurs['secondaire']], ['spaceBefore' => 200, 'spaceAfter' => 60, 'keepNext' => true]);
        $word->getDocInfo()->setTitle($titre)->setCreator($auteur)->setCompany($auteur);

        $marge = (int) Converter::cmToTwip(2);
        $section = $word->addSection(['paperSize' => 'A4', 'marginLeft' => $marge, 'marginRight' => $marge, 'marginTop' => $marge, 'marginBottom' => $marge]);

        $logo = app(Marque::class)->cheminMatriciel();
        if ($logo !== null) {
            $section->addImage($logo, ['height' => 42, 'wrappingStyle' => 'inline']);
        }

        Html::addHtml($section, $this->preparer($html, $couleurs['primaire']), false, false);

        return $word;
    }

    /**
     * Retire le CSS et ce que Word ignore, puis traduit les classes en styles en ligne.
     */
    public function preparer(string $html, string $primaire = '0E7C7B'): string
    {
        $html = (string) preg_replace('#<style\b[^>]*>.*?</style>#si', '', $html);
        // Le logo est ajouté par construire() (PhpWord ne lit pas les images en data URI).
        $html = (string) preg_replace('#<img\b[^>]*>#i', '', $html);
        $html = (string) preg_replace('#\s(role|aria-[a-z]+)="[^"]*"#i', '', $html);

        // Cellules des tableaux à bordures : on annote chaque <td> du tableau concerné.
        $html = (string) preg_replace_callback('#<table class="([^"]+)"(.*?)</table>#s', function (array $m) {
            $style = self::CELLULES[$m[1]] ?? null;
            $contenu = $style ? str_replace('<td>', '<td style="'.$style.'">', $m[2]) : $m[2];

            return '<table class="'.$m[1].'"'.$contenu.'</table>';
        }, $html);

        return (string) preg_replace_callback('#class="([^"]+)"#', function (array $m) use ($primaire) {
            $styles = array_filter(array_map(fn (string $c) => isset(self::STYLES[$c]) ? str_replace('#0E7C7B', '#'.$primaire, self::STYLES[$c]) : null, explode(' ', $m[1])));

            return $styles === [] ? '' : 'style="'.implode('; ', $styles).'"';
        }, $html);
    }
}
