<?php

namespace App\Exports;

use App\Exports\Feuilles\BalanceFeuille;
use App\Exports\Feuilles\EcrituresFeuille;
use App\Models\Centre;
use App\Services\Comptabilite\Ecritures;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;

/**
 * Export comptable d'une période : .xlsx (feuilles Écritures et Balance) ou .csv
 * (écritures seules, séparateur « ; », décimales à la virgule, UTF-8 avec BOM).
 */
final class EcrituresExport implements Export, WithMultipleSheets, WithProperties
{
    public function __construct(private readonly CarbonImmutable $du, private readonly CarbonImmutable $au) {}

    public function nomFichier(string $extension = 'xlsx'): string
    {
        return 'ecritures-'.$this->du->format('Y-m-d').'-au-'.$this->au->format('Y-m-d').'.'.$extension;
    }

    public function sheets(): array
    {
        $service = app(Ecritures::class);
        $ecritures = $service->periode($this->du, $this->au);

        return [new EcrituresFeuille($ecritures), new BalanceFeuille($service->balance($ecritures))];
    }

    public function properties(): array
    {
        $centre = Centre::current()->nom;

        return [
            'creator' => $centre,
            'company' => $centre,
            'title' => __('comptabilite.file_title', ['du' => Fmt::date($this->du), 'au' => Fmt::date($this->au)]),
        ];
    }

    /**
     * Fichier d'import Sage 100 (FEC) ou Ciel Compta (XIMPORT.TXT).
     */
    public function logiciel(string $format): string
    {
        $ecritures = app(Ecritures::class)->periode($this->du, $this->au);
        $formats = app(FormatsComptables::class);

        return $format === 'ciel' ? $formats->ciel($ecritures) : $formats->sage($ecritures);
    }

    /**
     * Contenu CSV des écritures (format importable par la plupart des logiciels comptables).
     */
    public function csv(): string
    {
        $ecritures = app(Ecritures::class)->periode($this->du, $this->au);
        $montant = fn (int $m) => $m === 0 ? '' : number_format($m / 1000, 3, ',', '');
        $flux = fopen('php://temp', 'r+');
        fwrite($flux, "\u{FEFF}");
        fputcsv($flux, [
            __('comptabilite.columns.journal'), __('comptabilite.columns.date'), __('comptabilite.columns.piece'),
            __('comptabilite.columns.compte'), __('comptabilite.columns.libelle'), __('comptabilite.columns.debit'),
            __('comptabilite.columns.credit'), __('comptabilite.columns.tiers'), __('comptabilite.columns.echeance'),
        ], ';', '"', '');
        foreach ($ecritures as $e) {
            fputcsv($flux, [
                $e['journal'], $e['date']->format('d/m/Y'), $e['piece'], $e['compte'], $e['libelle'],
                $montant($e['debit']), $montant($e['credit']), (string) $e['tiers'], $e['echeance']?->format('d/m/Y') ?? '',
            ], ';', '"', '');
        }
        rewind($flux);
        $contenu = (string) stream_get_contents($flux);
        fclose($flux);

        return $contenu;
    }
}
