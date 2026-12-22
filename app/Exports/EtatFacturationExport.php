<?php

namespace App\Exports;

use App\Exports\Feuilles\FacturesFeuille;
use App\Exports\Feuilles\SyntheseFeuille;
use App\Models\Centre;
use App\Services\EtatFacturation;
use App\Support\Fmt;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;

/**
 * État de facturation d'une période (.xlsx) : feuilles « Factures » et « Synthèse mensuelle ».
 */
final class EtatFacturationExport implements Export, WithMultipleSheets, WithProperties
{
    public function __construct(private readonly CarbonImmutable $du, private readonly CarbonImmutable $au) {}

    public function nomFichier(): string
    {
        return 'etat-facturation-'.$this->du->format('Y-m-d').'-au-'.$this->au->format('Y-m-d').'.xlsx';
    }

    public function sheets(): array
    {
        $etat = app(EtatFacturation::class);
        $lignes = $etat->lignes($this->du, $this->au);
        $totaux = $etat->totaux($lignes);

        return [
            new FacturesFeuille($lignes, $totaux),
            new SyntheseFeuille($etat->synthese($lignes), $totaux, $lignes->where('annulee', true)->count()),
        ];
    }

    public function properties(): array
    {
        $centre = Centre::current()->nom;

        return [
            'creator' => $centre,
            'company' => $centre,
            'title' => __('exports.title', ['du' => Fmt::date($this->du), 'au' => Fmt::date($this->au)]),
        ];
    }
}
