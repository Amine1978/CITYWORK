<?php

namespace App\Exports;

use App\Enums\ModeReglement;
use App\Exports\Feuilles\EffetsFeuille;
use App\Models\Centre;
use App\Services\Tresorerie;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;

/**
 * Chèques et traites à encaisser (.xlsx), selon les filtres de la page.
 */
final class EffetsExport implements Export, WithMultipleSheets, WithProperties
{
    public function __construct(
        private readonly ?ModeReglement $type = null,
        private readonly ?string $etat = null,
        private readonly string $recherche = '',
    ) {}

    public function nomFichier(): string
    {
        return 'cheques-traites-a-encaisser-'.CarbonImmutable::today()->format('Y-m-d').'.xlsx';
    }

    public function sheets(): array
    {
        $tresorerie = app(Tresorerie::class);
        $today = CarbonImmutable::today();

        return [new EffetsFeuille(
            $tresorerie->aEncaisser($this->type, $this->etat, $this->recherche, $today)->get(),
            $tresorerie->delaiCheque(),
            $today,
        )];
    }

    public function properties(): array
    {
        $centre = Centre::current()->nom;

        return ['creator' => $centre, 'company' => $centre, 'title' => __('nav.effets.index')];
    }
}
