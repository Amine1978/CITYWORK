<?php

namespace App\Exports;

use App\Enums\ModeReglement;
use App\Exports\Feuilles\JournalFeuille;
use App\Exports\Feuilles\ParModeFeuille;
use App\Exports\Feuilles\TableauFeuille;
use App\Models\Centre;
use App\Models\DepensePaiement;
use App\Services\Depenses\Caisse;
use App\Services\Tresorerie;
use App\Support\Fmt;
use App\Support\Money;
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
        private readonly bool $sorties = false,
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
            ...($this->sorties ? [$this->feuilleSorties(), $this->feuilleCaisse()] : []),
        ];
    }

    private function feuilleSorties(): TableauFeuille
    {
        $c = fn (string $cle): string => __('tresorerie.columns.'.$cle);
        $paiements = DepensePaiement::query()->sorties()->whereBetween('date', [$this->du->toDateString(), $this->au->toDateString()])
            ->when($this->mode, fn ($q) => $q->where('mode', $this->mode?->value))->with('depense.fournisseur')->orderBy('date')->orderBy('id')->get();

        return new TableauFeuille(__('tresorerie.sheets.sorties'), [
            [$c('date'), 'date'], [$c('mode'), 'texte'], [__('depenses.fields.detail'), 'texte'], [__('depenses.fields.fournisseur_id'), 'texte'],
            [$c('compte'), 'texte'], [__('depenses.fields.libelle'), 'texte'], [$c('montant'), 'montant'], [__('depenses.fields.debite_le'), 'date'],
        ], $paiements->map(fn (DepensePaiement $p) => [
            $p->date, $p->mode->label(), $p->detail(), $p->depense->fournisseur?->nom, $p->depense->fournisseur?->compte_comptable, $p->depense->libelle, $p->montant, $p->rapproche_le,
        ])->values()->all(), [__('exports.total'), null, null, null, null, null, Money::ofMillimes((int) $paiements->sum(fn (DepensePaiement $p) => $p->montant->millimes)), null]);
    }

    private function feuilleCaisse(): TableauFeuille
    {
        $caisse = app(Caisse::class)->periode($this->du, $this->au);
        $m = fn (int $v): ?Money => $v === 0 ? null : Money::ofMillimes($v);

        return new TableauFeuille(__('tresorerie.sheets.caisse'), [
            [__('tresorerie.columns.date'), 'date'], [__('tresorerie.columns.type'), 'texte'], [__('depenses.caisse.label'), 'texte'],
            [__('depenses.caisse.in'), 'montant'], [__('depenses.caisse.out'), 'montant'], [__('depenses.caisse.balance'), 'montant'],
        ], [
            [$this->du, null, __('depenses.caisse.start'), null, null, $caisse['debut']],
            ...array_map(fn (array $l) => [$l['date'], __('depenses.caisse.types.'.$l['type']), $l['libelle'], $m($l['entree']), $m($l['sortie']), Money::ofMillimes($l['solde'])], $caisse['mouvements']),
        ], [__('exports.total'), null, null, $caisse['entrees'], $caisse['sorties'], $caisse['fin']]);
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
