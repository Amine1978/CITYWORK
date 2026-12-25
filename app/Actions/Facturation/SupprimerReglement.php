<?php

namespace App\Actions\Facturation;

use App\Models\Facture;
use App\Models\Reglement;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Supprime un règlement saisi par erreur et recalcule le statut de la facture.
 * Un règlement rapproché avec le relevé bancaire n'est pas supprimable.
 */
class SupprimerReglement
{
    public function handle(Reglement $reglement): Facture
    {
        return DB::transaction(function () use ($reglement) {
            $facture = Facture::query()->whereKey($reglement->facture_id)->lockForUpdate()->firstOrFail();

            if ($reglement->rapproche_le !== null) {
                throw new DomainException(__('factures.errors.reconciled'));
            }
            if ($reglement->mode->estEnLigne()) {
                throw new DomainException(__('paiements.errors.delete_online'));
            }

            $reglement->delete();
            $facture->recalculer();

            return $facture;
        });
    }
}
