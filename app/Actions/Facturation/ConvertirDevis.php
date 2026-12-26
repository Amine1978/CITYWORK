<?php

namespace App\Actions\Facturation;

use App\Enums\StatutDevis;
use App\Enums\TypeFacture;
use App\Models\Devis;
use App\Models\DevisLigne;
use App\Models\Facture;
use App\Support\Fmt;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Convertit un devis en facture, une seule fois. La facture porte la référence du devis
 * et ne compte pas comme facture d'abonnement du mois.
 */
class ConvertirDevis
{
    public function __construct(private readonly EmettreFacture $emettre) {}

    public function handle(Devis $devis): Facture
    {
        return DB::transaction(function () use ($devis) {
            $devis = Devis::query()->with(['client', 'lignes'])->whereKey($devis->id)->lockForUpdate()->firstOrFail();

            if ($devis->statut === StatutDevis::Converti) {
                throw new DomainException(__('devis.errors.already_converted', ['numero' => $devis->numero]));
            }
            if ($devis->client === null) {
                // Devis adressé à un prospect : il doit d'abord devenir client.
                throw new DomainException(__('devis.errors.prospect'));
            }
            if ($devis->estExpire()) {
                throw new DomainException(__('devis.errors.expired', ['date' => Fmt::date($devis->valable_jusqu_au)]));
            }

            $facture = $this->emettre->handle($devis->client, TypeFacture::Devis, $devis->lignes->map(fn (DevisLigne $l) => [
                'designation' => $l->designation,
                'quantite' => $l->quantite,
                'unite' => $l->unite,
                'prix_unitaire' => $l->prix_unitaire,
                'formule_id' => $devis->formule_id,
            ])->values()->all(), [
                'devis_id' => $devis->id,
                'periode_du' => $devis->periode_du,
                'periode_au' => $devis->periode_au,
            ]);

            $devis->update(['statut' => StatutDevis::Converti]);

            return $facture;
        });
    }
}
