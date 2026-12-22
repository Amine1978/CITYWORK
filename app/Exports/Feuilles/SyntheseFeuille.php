<?php

namespace App\Exports\Feuilles;

use App\Services\EtatFacturation;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Feuille « Synthèse mensuelle » de l'état de facturation.
 *
 * @phpstan-import-type Mois from EtatFacturation
 */
final class SyntheseFeuille extends Feuille
{
    /**
     * @param  Collection<int, Mois>  $mois
     * @param  array{nombre: int, ht: Money, tva: Money, ttc: Money, timbre: Money, net: Money, regle: Money, reste: Money}  $somme
     */
    public function __construct(private readonly Collection $mois, private readonly array $somme, private readonly int $annulees) {}

    public function title(): string
    {
        return __('exports.sheets.synthese');
    }

    protected function colonnes(): array
    {
        $c = fn (string $cle) => __('exports.columns.'.$cle);

        return [
            [$c('mois'), 'texte'], [$c('nombre'), 'entier'], [$c('ht'), 'montant'], [$c('tva'), 'montant'],
            [$c('net'), 'montant'], [$c('encaisse'), 'montant'], [$c('reste'), 'montant'],
        ];
    }

    protected function lignes(): iterable
    {
        foreach ($this->mois as $m) {
            yield [$m['libelle'], $m['nombre'], $m['ht'], $m['tva'], $m['net'], $m['encaisse'], $m['reste']];
        }
    }

    protected function totaux(): array
    {
        $s = $this->somme;

        return [__('exports.total'), $s['nombre'], $s['ht'], $s['tva'], $s['net'], $s['regle'], $s['reste']];
    }

    protected function notes(): array
    {
        return $this->annulees > 0 ? [trans_choice('exports.cancelled_note', $this->annulees, ['count' => $this->annulees])] : [];
    }
}
