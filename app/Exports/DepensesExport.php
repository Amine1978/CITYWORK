<?php

namespace App\Exports;

use App\Exports\Feuilles\TableauFeuille;
use App\Models\Depense;
use App\Models\DepensePaiement;
use App\Support\Money;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Dépenses (.xlsx) : feuilles « Dépenses », « TVA par taux » et « Paiements ».
 */
final class DepensesExport implements Export, WithMultipleSheets
{
    /**
     * @param  Collection<int, Depense>  $depenses  avec fournisseur, catégorie et paiements
     */
    public function __construct(private readonly Collection $depenses) {}

    public function sheets(): array
    {
        $t = fn (string $cle): string => __('depenses.fields.'.$cle);
        $somme = fn (callable $valeur): Money => Money::ofMillimes((int) $this->depenses->sum($valeur));
        $paiements = $this->depenses->flatMap(fn (Depense $d) => $d->paiements->map(fn (DepensePaiement $p) => [$d, $p]))->values();

        return [
            new TableauFeuille(__('depenses.title'), [
                [$t('piece'), 'texte'], [$t('date'), 'date'], [$t('fournisseur_id'), 'texte'], [$t('compte_comptable'), 'texte'], [$t('numero_piece'), 'texte'], [$t('libelle'), 'texte'],
                [$t('categorie_id'), 'texte'], [$t('compte'), 'texte'], [$t('total_ht'), 'montant'], [$t('tva'), 'montant'], [$t('timbre'), 'montant'], [$t('net'), 'montant'],
                [$t('echeance'), 'date'], [$t('statut'), 'texte'], [$t('regle'), 'montant'], [$t('reste'), 'montant'],
            ], $this->depenses->map(fn (Depense $d) => [
                $d->piece(), $d->date, $d->fournisseur?->nom, $d->fournisseur?->compte_comptable, $d->numero_piece, $d->libelle,
                $d->categorie->nom, $d->categorie->compte, $d->total_ht, $d->tva, $d->timbre, $d->net,
                $d->echeance, $d->statut->label(), $d->montant_regle, $d->reste(),
            ])->values()->all(), [
                __('exports.total'), null, null, null, null, null, null, null,
                $somme(fn (Depense $d) => $d->total_ht->millimes), $somme(fn (Depense $d) => $d->tva->millimes), $somme(fn (Depense $d) => $d->timbre->millimes),
                $somme(fn (Depense $d) => $d->net->millimes), null, null, $somme(fn (Depense $d) => $d->montant_regle->millimes), $somme(fn (Depense $d) => $d->reste()->millimes),
            ]),
            new TableauFeuille(__('depenses.form.tva_par_taux'), [
                [$t('piece'), 'texte'], [$t('date'), 'date'], [$t('fournisseur_id'), 'texte'], [$t('libelle'), 'texte'], [$t('taux'), 'texte'],
                [$t('total_ht'), 'montant'], [$t('tva'), 'montant'], [$t('tva_deductible'), 'montant'],
            ], $this->depenses->flatMap(fn (Depense $d) => array_map(fn (array $l) => [
                $d->piece(), $d->date, $d->fournisseur?->nom, $d->libelle, Depense::libelleTaux($l['taux']), $l['ht'], $l['tva'], $d->tva_deductible ? $l['tva'] : Money::zero(),
            ], $d->ventilation()))->values()->all(), [
                __('exports.total'), null, null, null, null, $somme(fn (Depense $d) => $d->total_ht->millimes), $somme(fn (Depense $d) => $d->tva->millimes),
                $somme(fn (Depense $d) => $d->tva_deductible ? $d->tva->millimes : 0),
            ]),
            new TableauFeuille(__('depenses.payments'), [
                [$t('date'), 'date'], [$t('piece'), 'texte'], [$t('fournisseur_id'), 'texte'], [$t('libelle'), 'texte'], [$t('mode'), 'texte'], [$t('detail'), 'texte'],
                [$t('montant'), 'montant'], [$t('debite_le'), 'date'],
            ], $paiements->map(fn (array $x) => [
                $x[1]->date, $x[0]->piece(), $x[0]->fournisseur?->nom, $x[0]->libelle, $x[1]->mode->label(), $x[1]->detail(), $x[1]->montant, $x[1]->rapproche_le,
            ])->all(), [__('exports.total'), null, null, null, null, null, Money::ofMillimes((int) $paiements->sum(fn (array $x) => $x[1]->montant->millimes)), null]),
        ];
    }
}
