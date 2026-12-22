<?php

namespace App\Exports\Feuilles;

use App\Services\Comptabilite\Ecritures;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Feuille « Écritures » : une ligne par mouvement (journal, date, pièce, compte, libellé,
 * débit, crédit, tiers, échéance), ligne de totaux.
 *
 * @phpstan-import-type Ecriture from Ecritures
 */
final class EcrituresFeuille extends Feuille
{
    /**
     * @param  Collection<int, Ecriture>  $ecritures
     */
    public function __construct(private readonly Collection $ecritures) {}

    public function title(): string
    {
        return __('comptabilite.sheets.ecritures');
    }

    protected function colonnes(): array
    {
        return [
            [__('comptabilite.columns.journal'), 'texte'],
            [__('comptabilite.columns.date'), 'date'],
            [__('comptabilite.columns.piece'), 'texte'],
            [__('comptabilite.columns.compte'), 'texte'],
            [__('comptabilite.columns.libelle'), 'texte'],
            [__('comptabilite.columns.debit'), 'montant'],
            [__('comptabilite.columns.credit'), 'montant'],
            [__('comptabilite.columns.tiers'), 'texte'],
            [__('comptabilite.columns.echeance'), 'date'],
        ];
    }

    protected function lignes(): iterable
    {
        foreach ($this->ecritures as $e) {
            yield [
                $e['journal'], $e['date'], $e['piece'], $e['compte'], $e['libelle'],
                $e['debit'] ? Money::ofMillimes($e['debit']) : null,
                $e['credit'] ? Money::ofMillimes($e['credit']) : null,
                $e['tiers'], $e['echeance'],
            ];
        }
    }

    protected function totaux(): array
    {
        return [__('exports.total'), null, null, null, null,
            Money::ofMillimes((int) $this->ecritures->sum('debit')), Money::ofMillimes((int) $this->ecritures->sum('credit')), null, null];
    }
}
