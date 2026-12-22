<?php

namespace App\Exports\Feuilles;

use App\Models\Reglement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Feuille des chèques et traites à encaisser.
 */
final class EffetsFeuille extends Feuille
{
    /**
     * @param  Collection<int, Reglement>  $effets
     */
    public function __construct(
        private readonly Collection $effets,
        private readonly int $delaiCheque,
        private readonly CarbonImmutable $today,
    ) {}

    public function title(): string
    {
        return __('tresorerie.sheets.effets');
    }

    protected function colonnes(): array
    {
        $c = fn (string $cle) => __('tresorerie.columns.'.$cle);

        return [
            [$c('type'), 'texte'], [$c('numero'), 'texte'], [$c('banque'), 'texte'], [$c('recu_le'), 'date'],
            [$c('a_encaisser_le'), 'date'], [$c('retard'), 'entier'], [$c('facture'), 'texte'], [$c('client'), 'texte'],
            [$c('compte'), 'texte'], [$c('montant'), 'montant'],
        ];
    }

    protected function lignes(): iterable
    {
        foreach ($this->effets as $r) {
            yield [
                $r->mode->label(), $r->numero, $r->banque, $r->date, $r->limiteEncaissement($this->delaiCheque),
                $r->joursRetardEncaissement($this->delaiCheque, $this->today), $r->facture->numero,
                $r->facture->client->raison_sociale, $r->facture->client->compte_comptable, $r->montant,
            ];
        }
    }

    protected function totaux(): array
    {
        $total = Money::ofMillimes((int) $this->effets->sum(fn (Reglement $r) => $r->montant->millimes));

        return [__('exports.total'), null, null, null, null, null, null, null, null, $total];
    }

    protected function notes(): array
    {
        return [__('tresorerie.effects.export_note', ['jours' => $this->delaiCheque])];
    }
}
