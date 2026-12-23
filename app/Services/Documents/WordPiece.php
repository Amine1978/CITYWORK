<?php

namespace App\Services\Documents;

use App\Services\Marque;
use App\Support\Charte\Charte;
use App\Support\Documents;
use PhpOffice\PhpWord\Element\Cell;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\SimpleType\JcTable;

/**
 * Construit le .docx d'une pièce (facture, devis, avoir) à partir des mêmes données que
 * l'aperçu et le PDF (App\Support\Documents), avec les couleurs du modèle choisi.
 *
 * @phpstan-import-type Doc from Documents
 */
final class WordPiece
{
    /** Largeur utile d'une page A4 avec 1,8 cm de marges, en twips. */
    private const LARGEUR = 9866;

    private const GRIS = '5B6B72';

    private const FILET = 'E3E8EA';

    /** @var array<string, array{accent: string, entete: string|null, enteteTexte: string}> */
    private const MODELES = [
        'classique' => ['accent' => '1F3A5F', 'entete' => '1F3A5F', 'enteteTexte' => 'FFFFFF'],
        'moderne' => ['accent' => '0E7C7B', 'entete' => 'D9EFEE', 'enteteTexte' => '0B4F4E'],
        'sobre' => ['accent' => '111111', 'entete' => null, 'enteteTexte' => '111111'],
    ];

    /**
     * @param  Doc  $doc
     */
    public function construire(array $doc): PhpWord
    {
        $m = $this->modele($doc['modele']);

        $word = new PhpWord;
        $word->setDefaultFontName('Arial');
        $word->setDefaultFontSize(10);
        $word->setDefaultParagraphStyle(['spaceAfter' => 0, 'spaceBefore' => 0]);
        $word->getDocInfo()->setTitle($doc['title'])->setCreator($doc['emetteur']['nom'])->setCompany($doc['emetteur']['nom']);

        $marge = (int) Converter::cmToTwip(1.8);
        $section = $word->addSection(['paperSize' => 'A4', 'marginLeft' => $marge, 'marginRight' => $marge, 'marginTop' => $marge, 'marginBottom' => $marge]);

        $this->entete($section, $doc, $m);
        $this->titre($section, $doc, $m);
        $this->destinataire($section, $doc, $m);
        $this->lignes($section, $doc, $m);
        $this->totaux($section, $doc, $m);
        $this->reglements($section, $doc);
        $this->signature($section, $doc);
        $this->notes($section, $doc);

        return $word;
    }

    /**
     * Couleurs du modèle, adaptées à la charte du centre.
     *
     * @return array{accent: string, entete: string|null, enteteTexte: string}
     */
    private function modele(string $modele): array
    {
        $c = Charte::documents();

        return match ($modele) {
            'moderne' => ['accent' => $c['primaire'], 'entete' => $c['pastel'], 'enteteTexte' => $c['fonce']],
            'sobre' => self::MODELES['sobre'],
            default => ['accent' => $c['secondaire'], 'entete' => $c['secondaire'], 'enteteTexte' => 'FFFFFF'],
        };
    }

    /**
     * @param  Doc  $doc
     * @param  array{accent: string, entete: string|null, enteteTexte: string}  $m
     */
    private function entete(Section $section, array $doc, array $m): void
    {
        $table = $section->addTable(['width' => self::LARGEUR, 'cellMargin' => 0]);
        $row = $table->addRow();

        $gauche = $row->addCell(5600);
        $logo = app(Marque::class)->cheminMatriciel();
        if ($logo !== null) {
            $gauche->addImage($logo, ['height' => 42, 'wrappingStyle' => 'inline']);
        }
        $gauche->addText($doc['emetteur']['nom'], ['bold' => true, 'size' => 15, 'color' => $m['accent']], ['spaceAfter' => 60]);
        foreach ($doc['emetteur']['lignes'] as $l) {
            $gauche->addText($l, ['color' => self::GRIS, 'size' => 9]);
        }

        $droite = $row->addCell(self::LARGEUR - 5600);
        $meta = $droite->addTable(['alignment' => JcTable::END, 'cellMargin' => 30]);
        foreach ($doc['meta'] as [$label, $valeur]) {
            $r = $meta->addRow();
            $r->addCell(1700)->addText($label, ['color' => self::GRIS, 'size' => 9]);
            $r->addCell(2300)->addText($valeur, ['bold' => true, 'size' => 9], ['alignment' => Jc::END]);
        }

        // Word exige qu'une cellule se termine par un paragraphe, même après un tableau imbriqué.
        $droite->addText('', ['size' => 2]);

        if ($doc['stamp']) {
            $couleur = $doc['stamp']['tone'] === 'danger' ? 'C62828' : '1B8A5A';
            $tampon = $droite->addTable(['alignment' => JcTable::END, 'borderSize' => 18, 'borderColor' => $couleur, 'cellMargin' => 80]);
            $tampon->addRow()->addCell(2200)->addText(mb_strtoupper($doc['stamp']['label']), ['bold' => true, 'size' => 14, 'color' => $couleur, 'spacing' => 40], ['alignment' => Jc::CENTER]);
            $droite->addText('', ['size' => 2]);
        }
    }

    /**
     * @param  Doc  $doc
     * @param  array{accent: string, entete: string|null, enteteTexte: string}  $m
     */
    private function titre(Section $section, array $doc, array $m): void
    {
        $section->addTextBreak(1, ['size' => 10]);
        $style = match ($doc['modele']) {
            'moderne' => [['bgColor' => $m['accent']], ['bold' => true, 'size' => 16, 'color' => 'FFFFFF']],
            'sobre' => [['borderBottomSize' => 6, 'borderBottomColor' => '111111'], ['size' => 15, 'color' => '111111', 'allCaps' => true, 'spacing' => 60]],
            default => [['borderBottomSize' => 24, 'borderBottomColor' => $m['accent']], ['bold' => true, 'size' => 16, 'color' => $m['accent']]],
        };
        $table = $section->addTable(['width' => self::LARGEUR, 'cellMargin' => 100]);
        $table->addRow()->addCell(self::LARGEUR, $style[0])->addText($doc['title'], $style[1]);
        $section->addTextBreak(1, ['size' => 8]);
    }

    /**
     * @param  Doc  $doc
     * @param  array{accent: string, entete: string|null, enteteTexte: string}  $m
     */
    private function destinataire(Section $section, array $doc, array $m): void
    {
        $bord = $doc['modele'] === 'sobre'
            ? ['borderLeftSize' => 8, 'borderLeftColor' => '111111']
            : ['borderSize' => 6, 'borderColor' => $doc['modele'] === 'moderne' ? 'D9EFEE' : self::FILET] + ($doc['modele'] === 'moderne' ? ['bgColor' => 'F4F9F9'] : []);

        $table = $section->addTable(['cellMargin' => 120]);
        $cell = $table->addRow()->addCell(4900, $bord);
        $cell->addText(mb_strtoupper($doc['destinataire']['label']), ['bold' => true, 'size' => 8, 'color' => self::GRIS, 'spacing' => 20]);
        $cell->addText($doc['destinataire']['nom'], ['bold' => true, 'size' => 11]);
        foreach ($doc['destinataire']['lignes'] as $l) {
            $cell->addText($l, ['color' => self::GRIS, 'size' => 9]);
        }
        $section->addTextBreak(1, ['size' => 8]);
    }

    /**
     * @param  Doc  $doc
     * @param  array{accent: string, entete: string|null, enteteTexte: string}  $m
     */
    private function lignes(Section $section, array $doc, array $m): void
    {
        $largeurs = [5466, 1200, 1500, 1700];
        $table = $section->addTable(['width' => self::LARGEUR, 'cellMargin' => 90]);

        $tete = $m['entete'] !== null
            ? ['bgColor' => $m['entete']]
            : ['borderBottomSize' => 12, 'borderBottomColor' => '111111'];
        $row = $table->addRow(null, ['tblHeader' => true]);
        foreach ([__('factures.doc.designation'), __('factures.doc.qty'), __('factures.doc.unit_price'), __('factures.doc.amount')] as $i => $titre) {
            $row->addCell($largeurs[$i], $tete)->addText($titre, ['bold' => true, 'size' => 8.5, 'color' => $m['enteteTexte']], ['alignment' => $i === 0 ? Jc::START : Jc::END]);
        }

        $filet = ['borderBottomSize' => 4, 'borderBottomColor' => self::FILET];
        foreach ($doc['lignes'] as $ligne) {
            $r = $table->addRow();
            $r->addCell($largeurs[0], $filet)->addText($ligne['designation']);
            $r->addCell($largeurs[1], $filet)->addText($ligne['quantite'], null, ['alignment' => Jc::END]);
            $r->addCell($largeurs[2], $filet)->addText($ligne['pu'], null, ['alignment' => Jc::END]);
            $r->addCell($largeurs[3], $filet)->addText($ligne['montant'], null, ['alignment' => Jc::END]);
        }
    }

    /**
     * @param  Doc  $doc
     * @param  array{accent: string, entete: string|null, enteteTexte: string}  $m
     */
    private function totaux(Section $section, array $doc, array $m): void
    {
        $section->addTextBreak(1, ['size' => 6]);
        $table = $section->addTable(['alignment' => JcTable::END, 'cellMargin' => 70]);
        foreach ($doc['totaux'] as [$label, $valeur, $fort]) {
            $r = $table->addRow();
            $style = $fort ? ['borderTopSize' => $doc['modele'] === 'sobre' ? 6 : 16, 'borderTopColor' => $doc['modele'] === 'moderne' ? $m['accent'] : $m['accent']] : [];
            $police = $fort ? ['bold' => true, 'size' => 11, 'color' => $doc['modele'] === 'moderne' ? '0B4F4E' : $m['accent']] : [];
            $r->addCell(2700, $style)->addText($label, $police);
            $r->addCell(1900, $style)->addText($valeur, $police, ['alignment' => Jc::END]);
        }
    }

    /**
     * @param  Doc  $doc
     */
    private function reglements(Section $section, array $doc): void
    {
        if ($doc['reglements'] === []) {
            return;
        }

        $section->addTextBreak(1, ['size' => 8]);
        $section->addText(__('factures.doc.payments'), ['bold' => true, 'size' => 10.5], ['spaceAfter' => 60]);

        $largeurs = [1800, 2600, 3366, 2100];
        $table = $section->addTable(['width' => self::LARGEUR, 'cellMargin' => 70]);
        $tete = ['borderBottomSize' => 6, 'borderBottomColor' => 'C9D2D6'];
        $row = $table->addRow();
        foreach ([__('factures.columns.date'), __('factures.payment.mode'), __('factures.payment.reference'), __('factures.payment.montant')] as $i => $titre) {
            $row->addCell($largeurs[$i], $tete)->addText($titre, ['bold' => true, 'size' => 8.5], ['alignment' => $i === 3 ? Jc::END : Jc::START]);
        }
        $filet = ['borderBottomSize' => 4, 'borderBottomColor' => 'EEF1F2'];
        foreach ($doc['reglements'] as [$date, $mode, $ref, $montant]) {
            $r = $table->addRow();
            $r->addCell($largeurs[0], $filet)->addText($date);
            $r->addCell($largeurs[1], $filet)->addText($mode);
            $r->addCell($largeurs[2], $filet)->addText($ref);
            $r->addCell($largeurs[3], $filet)->addText($montant, null, ['alignment' => Jc::END]);
        }
        $r = $table->addRow();
        $r->addCell($largeurs[0] + $largeurs[1] + $largeurs[2], ['gridSpan' => 3])->addText(__('factures.doc.rest'), ['bold' => true]);
        $r->addCell($largeurs[3])->addText((string) $doc['reste'], ['bold' => true], ['alignment' => Jc::END]);
    }

    /**
     * @param  Doc  $doc
     */
    private function signature(Section $section, array $doc): void
    {
        if ($doc['signature'] === null) {
            return;
        }

        $section->addTextBreak(1);
        $table = $section->addTable(['alignment' => JcTable::END, 'cellMargin' => 120]);
        $row = $table->addRow(1500);
        $cell = $row->addCell(4600, ['borderSize' => 6, 'borderColor' => '9AA8AE', 'borderStyle' => 'dashed']);
        $this->texteGris($cell, $doc['signature']);
    }

    /**
     * @param  Doc  $doc
     */
    private function notes(Section $section, array $doc): void
    {
        if (! empty($doc['ttn'])) {
            $section->addTextBreak(1);
            $table = $section->addTable(['cellMargin' => 0]);
            $row = $table->addRow();
            if ($doc['ttn']['qr']) {
                $png = base64_decode(substr($doc['ttn']['qr'], strlen('data:image/png;base64,')));
                $row->addCell(1700)->addImage($png, ['width' => 66, 'height' => 66]);
            }
            $cell = $row->addCell(self::LARGEUR - 1700);
            $cell->addText(mb_strtoupper(__('elfatoora.title')), ['bold' => true, 'size' => 8, 'color' => self::GRIS]);
            $cell->addText($doc['ttn']['mention'], ['size' => 9]);
            if ($doc['ttn']['simulation']) {
                $this->texteGris($cell, __('elfatoora.pdf.simulation'), 8);
            }
        }

        $section->addTextBreak(1);
        $table = $section->addTable(['width' => self::LARGEUR, 'cellMargin' => 0]);
        $cell = $table->addRow()->addCell(self::LARGEUR, ['borderTopSize' => 4, 'borderTopColor' => self::FILET]);
        foreach ($doc['notes'] as $note) {
            $this->texteGris($cell, $note, 8);
        }
    }

    private function texteGris(Cell $cell, string $texte, float $taille = 9): void
    {
        $cell->addText($texte, ['color' => self::GRIS, 'size' => $taille], ['spaceBefore' => 40]);
    }
}
