<?php

namespace App\Exports;

use App\Exports\Feuilles\TableauFeuille;
use App\Services\Tej\CertificatTej;
use App\Support\Money;
use App\Support\RetenueSource;
use App\Support\Tej;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * État mensuel des retenues à la source (.xlsx) : détail par certificat et synthèse par nature.
 */
final class RetenuesTejExport implements Export, WithMultipleSheets
{
    /**
     * @param  Collection<int, CertificatTej>  $certificats
     */
    public function __construct(private readonly Collection $certificats) {}

    public function sheets(): array
    {
        $t = fn (string $cle): string => __('tej.export.'.$cle);
        $nature = fn (?string $code): ?string => Tej::connu($code) ? __('tej.codes.'.$code) : null;

        return [
            new TableauFeuille($t('feuille'), [
                [$t('reference'), 'texte'], [$t('date'), 'date'], [$t('fournisseur'), 'texte'], [$t('identifiant'), 'texte'], [$t('personne'), 'texte'], [$t('facture'), 'texte'], [$t('date_facture'), 'date'],
                [$t('code'), 'texte'], [$t('nature'), 'texte'], [$t('taux_tva'), 'texte'], [$t('ht'), 'montant'], [$t('tva'), 'montant'], [$t('ttc'), 'montant'],
                [$t('taux'), 'texte'], [$t('rs'), 'montant'], [$t('rs_tva'), 'montant'], [$t('net'), 'montant'], [$t('controle'), 'texte'],
            ], $this->certificats->flatMap(fn (CertificatTej $c) => array_map(fn (array $o) => [
                $c->reference(), $c->date(), $c->fournisseur()?->nom, $c->fournisseur()?->matricule_fiscal, $c->personne, $c->paiement->depense->numero_piece, $c->paiement->depense->date,
                $c->dansFichier() ? $c->paiement->rs_code : null, $nature($c->paiement->rs_code), Tej::pourcent($o['taux_tva']), $o['ht'], $o['tva'], $o['ttc'],
                RetenueSource::libelle((int) $c->paiement->rs_taux, (string) $c->paiement->rs_base), $o['rs'], $o['taxe'], $o['net'],
                implode(' ; ', array_map(fn (string $p) => __('tej.problemes.'.$p), $c->problemes)) ?: null,
            ], $c->operations))->values()->all(), [
                __('exports.total'), null, null, null, null, null, null, null, null, null, self::total($this->certificats, 'ht'), self::total($this->certificats, 'tva'), self::total($this->certificats, 'ttc'),
                null, self::total($this->certificats, 'rs'), self::total($this->certificats, 'taxe'), self::total($this->certificats, 'net'), null,
            ], [$t('note')]),
            new TableauFeuille($t('synthese'), [
                [$t('code'), 'texte'], [$t('nature'), 'texte'], [$t('nombre'), 'entier'], [$t('ttc'), 'montant'], [$t('rs'), 'montant'], [$t('rs_tva'), 'montant'],
            ], $this->certificats->groupBy(fn (CertificatTej $c) => (string) $c->paiement->rs_code)->sortKeys()->map(fn (Collection $g, string $code) => [
                $code ?: '—', $nature($code), $g->count(), self::total($g, 'ttc'), self::total($g, 'rs'), self::total($g, 'taxe'),
            ])->values()->all(), [__('exports.total'), null, $this->certificats->count(), self::total($this->certificats, 'ttc'), self::total($this->certificats, 'rs'), self::total($this->certificats, 'taxe')]),
        ];
    }

    /**
     * @param  Collection<int, CertificatTej>  $certificats
     * @param  'ht'|'tva'|'ttc'|'rs'|'taxe'|'net'  $cle
     */
    private static function total(Collection $certificats, string $cle): Money
    {
        return Money::ofMillimes((int) $certificats->sum(fn (CertificatTej $c) => $c->total($cle)->millimes));
    }
}
