<?php

namespace App\Exports\Feuilles;

use App\Services\EtatFacturation;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Feuille « Factures » de l'état de facturation.
 *
 * @phpstan-import-type Ligne from EtatFacturation
 */
final class FacturesFeuille extends Feuille
{
    /**
     * @param  Collection<int, Ligne>  $donnees
     * @param  array{nombre: int, ht: Money, tva: Money, ttc: Money, timbre: Money, net: Money, regle: Money, reste: Money}  $somme
     */
    public function __construct(private readonly Collection $donnees, private readonly array $somme) {}

    public function title(): string
    {
        return __('exports.sheets.factures');
    }

    protected function colonnes(): array
    {
        $c = fn (string $cle) => __('exports.columns.'.$cle);

        return [
            [$c('numero'), 'texte'], [$c('date'), 'date'], [$c('client'), 'texte'], [$c('compte'), 'texte'],
            [$c('periode'), 'texte'], [$c('ht'), 'montant'], [$c('tva'), 'montant'], [$c('ttc'), 'montant'],
            [$c('timbre'), 'montant'], [$c('net'), 'montant'], [$c('statut'), 'texte'], [$c('regle'), 'montant'],
            [$c('reste'), 'montant'], [$c('modes'), 'texte'], [$c('dernier_reglement'), 'date'],
        ];
    }

    protected function lignes(): iterable
    {
        foreach ($this->donnees as $l) {
            yield [
                $l['numero'], $l['date'], $l['client'], $l['compte'], $l['periode'],
                $l['ht'], $l['tva'], $l['ttc'], $l['timbre'], $l['net'],
                $l['statut'], $l['regle'], $l['reste'], $l['modes'], $l['dernier_reglement'],
            ];
        }
    }

    protected function totaux(): array
    {
        $s = $this->somme;

        return [
            __('exports.total'), null, trans_choice('exports.invoices_count', $s['nombre'], ['count' => $s['nombre']]), null, null,
            $s['ht'], $s['tva'], $s['ttc'], $s['timbre'], $s['net'], null, $s['regle'], $s['reste'], null, null,
        ];
    }

    protected function notes(): array
    {
        $annulees = $this->donnees->where('annulee', true)->count();

        return $annulees > 0 ? [trans_choice('exports.cancelled_note', $annulees, ['count' => $annulees])] : [];
    }
}
