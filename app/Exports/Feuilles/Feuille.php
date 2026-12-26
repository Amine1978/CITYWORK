<?php

namespace App\Exports\Feuilles;

use App\Support\Charte\Charte;
use App\Support\Money;
use Carbon\CarbonInterface;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Feuille Excel écrite cellule par cellule, avec la mise en forme commune aux exports :
 * en-tête à la couleur de la charte, figé et filtrable, montants en dinars à trois décimales, dates jj/mm/aaaa,
 * ligne de totaux en gras.
 */
abstract class Feuille implements Export, WithEvents, WithTitle
{
    public const FORMAT_MONTANT = '#,##0.000';

    public const FORMAT_DATE = 'dd/mm/yyyy';

    /** Valeur déjà en pour cent (12,5 → « 12,5 % »). */
    public const FORMAT_POURCENT = '0.0" %"';

    /**
     * @return list<array{0: string, 1: string}> intitulé et type (texte, montant, date, entier, pourcent) de chaque colonne
     */
    abstract protected function colonnes(): array;

    /**
     * @return iterable<int, list<string|int|float|Money|CarbonInterface|null>>
     */
    abstract protected function lignes(): iterable;

    /**
     * @return list<string|int|float|Money|CarbonInterface|null>|null
     */
    protected function totaux(): ?array
    {
        return null;
    }

    /**
     * @return list<string>
     */
    protected function notes(): array
    {
        return [];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $event) => $this->ecrire($event->sheet->getDelegate())];
    }

    private function ecrire(Worksheet $sheet): void
    {
        $colonnes = $this->colonnes();
        $derniere = Coordinate::stringFromColumnIndex(count($colonnes));

        foreach ($colonnes as $i => [$intitule]) {
            $sheet->setCellValue([$i + 1, 1], $intitule);
        }
        $entete = $sheet->getStyle('A1:'.$derniere.'1');
        $entete->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $entete->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(Charte::documents()['primaire']);
        $sheet->freezePane('A2');

        $r = 1;
        foreach ($this->lignes() as $ligne) {
            $this->ligne($sheet, ++$r, $ligne);
        }
        if ($r > 1) {
            $sheet->setAutoFilter('A1:'.$derniere.$r);
        }

        if (($totaux = $this->totaux()) !== null) {
            $this->ligne($sheet, ++$r, $totaux);
            $style = $sheet->getStyle('A'.$r.':'.$derniere.$r);
            $style->getFont()->setBold(true);
            $style->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);
        }

        // Formats par colonne, appliqués d'un coup à toute la plage de données.
        foreach ($colonnes as $i => [, $type]) {
            $format = match ($type) {
                'montant' => self::FORMAT_MONTANT,
                'date' => self::FORMAT_DATE,
                'pourcent' => self::FORMAT_POURCENT,
                default => null,
            };
            if ($format !== null && $r > 1) {
                $lettre = Coordinate::stringFromColumnIndex($i + 1);
                $sheet->getStyle($lettre.'2:'.$lettre.$r)->getNumberFormat()->setFormatCode($format);
            }
        }

        foreach ($this->notes() as $note) {
            $r += 2;
            $sheet->setCellValue('A'.$r, $note);
            $sheet->mergeCells('A'.$r.':'.$derniere.$r);
            $sheet->getStyle('A'.$r)->getFont()->setItalic(true)->getColor()->setRGB('5B6B72');
        }

        foreach (array_keys($colonnes) as $i) {
            $sheet->getColumnDimensionByColumn($i + 1)->setAutoSize(true);
        }
    }

    /**
     * @param  list<string|int|float|Money|CarbonInterface|null>  $valeurs
     */
    private function ligne(Worksheet $sheet, int $r, array $valeurs): void
    {
        foreach ($valeurs as $i => $v) {
            $cell = $sheet->getCell([$i + 1, $r]);

            match (true) {
                $v === null || $v === '' => null,
                $v instanceof Money => $cell->setValue($v->millimes / 1000),
                $v instanceof CarbonInterface => $cell->setValue(ExcelDate::dateTimeToExcel($v->toDateTime())),
                is_int($v) || is_float($v) => $cell->setValue($v),
                default => $cell->setValueExplicit($v, DataType::TYPE_STRING),
            };
        }
    }
}
