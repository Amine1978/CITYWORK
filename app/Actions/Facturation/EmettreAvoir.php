<?php

namespace App\Actions\Facturation;

use App\Enums\StatutFacture;
use App\Enums\TypeDocument;
use App\Models\Avoir;
use App\Models\Facture;
use App\Services\ElFatoora\ElFatoora;
use App\Services\Numerotation;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Annule une facture par un avoir du même montant (AV-AAAA-NNNN). La facture reste
 * telle qu'émise et passe au statut « annulée » ; le mois d'abonnement redevient
 * facturable. Seule une facture sans règlement peut être annulée.
 */
class EmettreAvoir
{
    public function __construct(private readonly Numerotation $numerotation) {}

    public function handle(Facture $facture, string $motif): Avoir
    {
        return DB::transaction(function () use ($facture, $motif) {
            $facture = Facture::query()->whereKey($facture->id)->lockForUpdate()->firstOrFail();

            if ($facture->estMemoire()) {
                // Un mémoire n'est pas une facture : il s'annule sans avoir (AnnulerMemoire).
                throw new DomainException(__('factures.memoire.errors.no_credit_note'));
            }
            if ($facture->statut === StatutFacture::Annulee) {
                throw new DomainException(__('factures.errors.already_cancelled'));
            }
            if ($facture->avoir()->exists()) {
                // Un avoir partiel (résiliation) existe déjà : la facture ne s'annule plus.
                throw new DomainException(__('factures.errors.already_credited'));
            }
            if (! $facture->montant_regle->isZero()) {
                throw new DomainException(__('factures.errors.cancel_paid'));
            }

            $date = CarbonImmutable::today();
            $avoir = Avoir::query()->create([
                'numero' => $this->numerotation->suivant(TypeDocument::Avoir, $date),
                'facture_id' => $facture->id,
                'date' => $date,
                'motif' => $motif,
                'taux_tva' => $facture->taux_tva,
                'total_ht' => $facture->total_ht,
                'tva' => $facture->tva,
                'timbre' => $facture->timbre,
                'net' => $facture->net,
                'cree_par' => auth()->id(),
            ]);

            $facture->statut = StatutFacture::Annulee;
            $facture->libererMois();
            $facture->save();
            app(ElFatoora::class)->planifier($avoir); // facture d'avoir électronique (TTN)

            return $avoir;
        });
    }
}
