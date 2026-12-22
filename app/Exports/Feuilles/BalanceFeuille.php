<?php

namespace App\Exports\Feuilles;

use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Feuille « Balance » : totaux débit, crédit et solde de chaque compte sur la période.
 */
final class BalanceFeuille extends Feuille
{
    /**
     * @param  Collection<string, array{compte: string, debit: int, credit: int, solde: int}>  $balance
     */
    public function __construct(private readonly Collection $balance) {}

    public function title(): string
    {
        return __('comptabilite.sheets.balance');
    }

    protected function colonnes(): array
    {
        return [
            [__('comptabilite.columns.compte'), 'texte'],
            [__('comptabilite.columns.debit'), 'montant'],
            [__('comptabilite.columns.credit'), 'montant'],
            [__('comptabilite.columns.solde'), 'montant'],
        ];
    }

    protected function lignes(): iterable
    {
        foreach ($this->balance as $l) {
            yield [$l['compte'], Money::ofMillimes($l['debit']), Money::ofMillimes($l['credit']), Money::ofMillimes($l['solde'])];
        }
    }

    protected function totaux(): array
    {
        return [__('exports.total'), Money::ofMillimes((int) $this->balance->sum('debit')), Money::ofMillimes((int) $this->balance->sum('credit')), Money::ofMillimes((int) $this->balance->sum('solde'))];
    }

    protected function notes(): array
    {
        return [__('comptabilite.balance_note')];
    }
}
