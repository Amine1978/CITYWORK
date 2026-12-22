<?php

namespace App\Exports\Feuilles;

use App\Services\Tresorerie;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Feuille « Par mode » : nombre et total des règlements par mode de paiement.
 *
 * @phpstan-import-type ParMode from Tresorerie
 */
final class ParModeFeuille extends Feuille
{
    /**
     * @param  Collection<int, ParMode>  $parMode
     * @param  array{nombre: int, montant: Money}  $total
     */
    public function __construct(private readonly Collection $parMode, private readonly array $total) {}

    public function title(): string
    {
        return __('tresorerie.sheets.par_mode');
    }

    protected function colonnes(): array
    {
        return [
            [__('tresorerie.columns.mode'), 'texte'],
            [__('tresorerie.columns.nombre'), 'entier'],
            [__('tresorerie.columns.montant'), 'montant'],
        ];
    }

    protected function lignes(): iterable
    {
        foreach ($this->parMode as $l) {
            yield [$l['mode']->label(), $l['nombre'], $l['montant']];
        }
    }

    protected function totaux(): array
    {
        return [__('exports.total'), $this->total['nombre'], $this->total['montant']];
    }
}
