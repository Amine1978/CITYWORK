<?php

namespace App\Exports;

use App\Enums\ModeReglement;
use App\Exports\Feuilles\JournalFeuille;
use App\Exports\Feuilles\ParModeFeuille;
use App\Models\Centre;
use App\Services\Tresorerie;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;

/**
 * Journal de caisse d'une période (.xlsx) : feuilles « Journal » et « Par mode ».
 */
final class JournalCaisseExport implements Export, WithMultipleSheets, WithProperties
{
    public function __construct(
        private readonly CarbonImmutable $du,
        private readonly CarbonImmutable $au,
        private readonly ?ModeReglement $mode = null,
    ) {}

    public function nomFichier(): string
    {
        return 'journal-caisse-'.$this->du->format('Y-m-d').'-au-'.$this->au->format('Y-m-d')
            .($this->mode ? '-'.$this->mode->value : '').'.xlsx';
    }

    public function sheets(): array
    {
        $tresorerie = app(Tresorerie::class);
        $parMode = $tresorerie->parMode($this->du, $this->au, $this->mode);
        $total = $tresorerie->total($parMode);

        return [
            new JournalFeuille($tresorerie->journal($this->du, $this->au, $this->mode)->get(), $total['montant']),
            new ParModeFeuille($parMode, $total),
        ];
    }

    public function properties(): array
    {
        $centre = Centre::current()->nom;

        return [
            'creator' => $centre,
            'company' => $centre,
            'title' => __('tresorerie.journal.export_title', ['du' => Fmt::date($this->du), 'au' => Fmt::date($this->au)]),
        ];
    }
}
