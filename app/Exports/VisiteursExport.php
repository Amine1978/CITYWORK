<?php

namespace App\Exports;

use App\Exports\Feuilles\VisiteursFeuille;
use App\Models\Centre;
use App\Models\Visiteur;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;

/**
 * Registre des visiteurs (.xlsx) entre deux dates (date d'arrivée, ou attendue si non venu).
 */
final class VisiteursExport implements Export, WithMultipleSheets, WithProperties
{
    public function __construct(private readonly CarbonImmutable $du, private readonly CarbonImmutable $au) {}

    public function nomFichier(): string
    {
        return __('visiteurs.export.fichier').'-'.$this->du->format('Y-m-d').'-'.$this->au->format('Y-m-d').'.xlsx';
    }

    public function sheets(): array
    {
        $debut = $this->du->startOfDay();
        $fin = $this->au->endOfDay();
        $visiteurs = Visiteur::query()->with('client:id,raison_sociale')
            ->where(fn ($q) => $q->whereBetween('arrive_le', [$debut, $fin])
                ->orWhere(fn ($w) => $w->whereNull('arrive_le')->whereBetween('attendu_le', [$debut, $fin])))
            ->orderByRaw('COALESCE(arrive_le, attendu_le)')->get();

        return [new VisiteursFeuille($visiteurs)];
    }

    public function properties(): array
    {
        $centre = Centre::current()->nom;

        return ['creator' => $centre, 'company' => $centre, 'title' => __('visiteurs.title')];
    }
}
