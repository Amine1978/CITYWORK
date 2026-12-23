<?php

namespace App\Actions\Facturation;

use App\Enums\StatutFacture;
use App\Models\Facture;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Annule un mémoire de règlement sans règlement. Un mémoire n'est pas une facture : pas
 * d'avoir, le motif est conservé sur la pièce. Le mois d'abonnement redevient facturable.
 */
class AnnulerMemoire
{
    public function handle(Facture $memoire, string $motif): Facture
    {
        return DB::transaction(function () use ($memoire, $motif) {
            $f = Facture::query()->whereKey($memoire->id)->lockForUpdate()->firstOrFail();

            if (! $f->estMemoire()) {
                throw new DomainException(__('factures.memoire.errors.not_memoire'));
            }
            if ($f->statut === StatutFacture::Annulee) {
                throw new DomainException(__('factures.errors.already_cancelled'));
            }
            if (! $f->montant_regle->isZero()) {
                throw new DomainException(__('factures.errors.cancel_paid'));
            }

            $f->statut = StatutFacture::Annulee;
            $f->mois_actif = null;
            $f->motif_annulation = $motif;
            $f->save();

            return $f;
        });
    }
}
