<?php

namespace App\Actions\Facturation;

use App\Enums\NatureFacture;
use App\Enums\StatutFacture;
use App\Enums\TypeDocument;
use App\Models\Facture;
use App\Services\ElFatoora\ElFatoora;
use App\Services\Numerotation;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Édite la facture d'un mémoire de règlement dès qu'il a reçu un règlement : numéro
 * FA-AAAA-NNNN, date du jour et coordonnées à jour. Lignes, totaux et règlements sont
 * repris tels quels ; le mémoire reste cité (numéro et date). Échéance : celle du
 * mémoire, ou la date de la facture si elle est passée.
 */
class EditerFacture
{
    public function __construct(private readonly Numerotation $numerotation) {}

    public function handle(Facture $memoire): Facture
    {
        return DB::transaction(function () use ($memoire) {
            $f = Facture::query()->whereKey($memoire->id)->lockForUpdate()->with('client')->firstOrFail();

            if (! $f->estMemoire()) {
                throw new DomainException(__('factures.memoire.errors.already_invoiced', ['numero' => $f->numero]));
            }
            if ($f->statut === StatutFacture::Annulee) {
                throw new DomainException(__('factures.memoire.errors.cancelled'));
            }
            if ($f->montant_regle->isZero()) {
                throw new DomainException(__('factures.memoire.errors.no_payment'));
            }

            $date = CarbonImmutable::today();
            $f->numero = $this->numerotation->suivant(TypeDocument::Facture, $date);
            $f->nature = NatureFacture::Facture;
            $f->date = $date;
            $f->echeance = $f->echeance->lessThan($date) ? $date : $f->echeance;
            $f->client_snapshot = EmettreFacture::coordonneesClient($f->client);
            $f->centre_snapshot = EmettreFacture::coordonneesCentre();
            $f->save();
            app(ElFatoora::class)->planifier($f); // facture électronique (TTN)

            return $f;
        });
    }
}
