<?php

namespace App\Exports\Feuilles;

use App\Models\Reglement;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Feuille « Journal » : détail des règlements de la période, avec le compte du client.
 */
final class JournalFeuille extends Feuille
{
    /**
     * @param  Collection<int, Reglement>  $reglements
     */
    public function __construct(private readonly Collection $reglements, private readonly Money $total) {}

    public function title(): string
    {
        return __('tresorerie.sheets.journal');
    }

    protected function colonnes(): array
    {
        $c = fn (string $cle) => __('tresorerie.columns.'.$cle);

        return [
            [$c('date'), 'date'], [$c('mode'), 'texte'], [$c('reference'), 'texte'], [$c('numero'), 'texte'],
            [$c('banque'), 'texte'], [$c('echeance'), 'date'], [$c('facture'), 'texte'], [$c('client'), 'texte'],
            [$c('compte'), 'texte'], [$c('montant'), 'montant'], [$c('encaisse_le'), 'date'], [$c('source'), 'texte'],
        ];
    }

    protected function lignes(): iterable
    {
        foreach ($this->reglements as $r) {
            yield [
                $r->date, $r->mode->label(), $r->reference, $r->numero, $r->banque, $r->echeance,
                $r->facture->numero, $r->facture->client->raison_sociale, $r->facture->client->compte_comptable,
                $r->montant, $r->rapproche_le, __('tresorerie.sources.'.$r->source),
            ];
        }
    }

    protected function totaux(): array
    {
        return [__('exports.total'), null, null, null, null, null, null, null, null, $this->total, null, null];
    }
}
