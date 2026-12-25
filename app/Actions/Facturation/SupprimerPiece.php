<?php

namespace App\Actions\Facturation;

use App\Enums\StatutDevis;
use App\Enums\StatutElFatoora;
use App\Enums\StatutFacture;
use App\Enums\StatutRelance;
use App\Enums\TypeDocument;
use App\Models\Avoir;
use App\Models\Carnet;
use App\Models\CarnetPassage;
use App\Models\Consommation;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\FactureElectronique;
use App\Models\FactureMois;
use App\Models\PaiementEnLigne;
use App\Models\Relance;
use App\Services\Numerotation;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Suppression d'une pièce émise par erreur (administrateur uniquement, après saisie de son
 * mot de passe et du mot « erreur »). Exception à l'immuabilité, encadrée pour garder une
 * numérotation sans trou :
 *
 *  - seule la dernière pièce de sa série (facture, mémoire ou avoir, par année) peut être
 *    supprimée ; son numéro est rendu et sera réattribué à la pièce suivante ;
 *  - la pièce n'a été ni transmise à El Fatoora (TTN), ni réglée, ni relancée ;
 *  - ses effets sont défaits : mois d'abonnement, consommations et réservations de salle
 *    redeviennent à facturer, le devis redevient convertible, les carnets non utilisés
 *    sont supprimés. Pour un avoir, la facture annulée redevient à payer.
 *
 * La suppression est tracée dans le journal d'audit avec le détail de la pièce.
 */
class SupprimerPiece
{
    /** Statuts El Fatoora où TTN a pu recevoir la pièce : suppression interdite. */
    private const TTN_RECUE = [StatutElFatoora::Envoyee, StatutElFatoora::Validee, StatutElFatoora::Erreur];

    public function __construct(private readonly Numerotation $numerotation) {}

    /**
     * Raison pour laquelle la pièce ne peut pas être supprimée, ou null si elle le peut.
     */
    public function refusFacture(Facture $facture): ?string
    {
        return DB::transaction(fn () => $this->verifierFacture($facture));
    }

    public function refusAvoir(Avoir $avoir): ?string
    {
        return DB::transaction(fn () => $this->verifierAvoir($avoir));
    }

    public function supprimerFacture(Facture $facture): void
    {
        DB::transaction(function () use ($facture) {
            // Le compteur est verrouillé (estDernier) avant la pièce, comme à l'émission.
            $facture = Facture::query()->withoutGlobalScopes()->whereKey($facture->id)->lockForUpdate()->firstOrFail();
            if (($refus = $this->verifierFacture($facture)) !== null) {
                throw new DomainException($refus);
            }

            $details = $this->details($facture->numero, $facture->client_id, $facture->net->millimes)
                + ['nature' => $facture->nature->value, 'type' => $facture->type->value, 'memoire_numero' => $facture->memoire_numero];

            // Effets de la pièce défaits.
            Consommation::query()->where('facture_id', $facture->id)->update(['facture_id' => null]);
            Consommation::query()->where('facture_annulee_id', $facture->id)->update(['facture_annulee_id' => null]);
            $carnets = Carnet::query()->withoutGlobalScopes()->where('facture_id', $facture->id)->pluck('id');
            CarnetPassage::query()->withoutGlobalScopes()->whereIn('carnet_id', $carnets)->delete();
            Carnet::query()->withoutGlobalScopes()->whereIn('id', $carnets)->delete();
            if ($facture->devis_id !== null) {
                Devis::query()->withoutGlobalScopes()->whereKey($facture->devis_id)->update(['statut' => StatutDevis::EnAttente->value]);
            }
            Relance::query()->where('facture_id', $facture->id)->delete(); // envois en échec seulement
            PaiementEnLigne::query()->withoutGlobalScopes()->where('facture_id', $facture->id)->delete(); // liens non payés
            FactureElectronique::query()->where('facture_id', $facture->id)->delete();
            FactureMois::query()->where('facture_id', $facture->id)->delete();
            DB::table('facture_lignes')->where('facture_id', $facture->id)->delete();
            // Requête directe : le modèle interdit la suppression (événement deleting).
            Facture::query()->withoutGlobalScopes()->whereKey($facture->id)->delete();

            // Numéros rendus : la série reste sans trou.
            if ($facture->estMemoire()) {
                $this->numerotation->rendre(TypeDocument::Memoire, $facture->numero);
            } else {
                $this->numerotation->rendre(TypeDocument::Facture, $facture->numero);
                if ($facture->memoire_numero !== null) {
                    $this->numerotation->rendre(TypeDocument::Memoire, $facture->memoire_numero);
                }
            }

            activity('factures')->event('deleted')->withProperties($details)
                ->log(__('factures.suppression.log', ['numero' => $details['numero']]));
        });
    }

    public function supprimerAvoir(Avoir $avoir): void
    {
        DB::transaction(function () use ($avoir) {
            $avoir = Avoir::query()->withoutGlobalScopes()->whereKey($avoir->id)->lockForUpdate()->firstOrFail();
            if (($refus = $this->verifierAvoir($avoir)) !== null) {
                throw new DomainException($refus);
            }
            $facture = Facture::query()->withoutGlobalScopes()->whereKey($avoir->facture_id)->lockForUpdate()->firstOrFail();
            $details = $this->details($avoir->numero, $facture->client_id, $avoir->net->millimes) + ['facture' => $facture->numero];

            FactureElectronique::query()->where('avoir_id', $avoir->id)->delete();
            Avoir::query()->withoutGlobalScopes()->whereKey($avoir->id)->delete();

            // La facture n'est plus annulée : mois, consommations et carnets lui reviennent.
            if ($facture->mois !== null) {
                $facture->mois_actif = $facture->mois;
                foreach (FactureMois::query()->where('facture_id', $facture->id)->get() as $m) {
                    $m->update(['mois_actif' => $m->mois]);
                }
            }
            Consommation::query()->where('facture_annulee_id', $facture->id)->whereNull('facture_id')
                ->update(['facture_id' => $facture->id, 'facture_annulee_id' => null]);
            Carnet::query()->withoutGlobalScopes()->where('facture_id', $facture->id)->update(['annule_le' => null]);
            $facture->statut = StatutFacture::APayer;
            $facture->save();
            $facture->recalculer();

            $this->numerotation->rendre(TypeDocument::Avoir, $avoir->numero);

            activity('factures')->event('deleted')->withProperties($details)
                ->log(__('factures.suppression.log_avoir', ['numero' => $avoir->numero, 'facture' => $facture->numero]));
        });
    }

    private function verifierFacture(Facture $facture): ?string
    {
        $n = ['numero' => $facture->numero];

        if ($facture->avoir()->exists()) {
            return __('factures.suppression.refus.avoir', $n + ['avoir' => (string) $facture->avoir()->value('numero')]);
        }
        $serie = $facture->estMemoire() ? TypeDocument::Memoire : TypeDocument::Facture;
        if (! $this->numerotation->estDernier($serie, $facture->numero)) {
            return __('factures.suppression.refus.pas_dernier', $n);
        }
        if ($facture->vientDUnMemoire() && ! $this->numerotation->estDernier(TypeDocument::Memoire, (string) $facture->memoire_numero)) {
            return __('factures.suppression.refus.memoire_pas_dernier', $n + ['memoire' => $facture->memoire_numero]);
        }
        if ($facture->reglements()->exists() || ! $facture->montant_regle->isZero()) {
            return __('factures.suppression.refus.reglee', $n);
        }
        if (FactureElectronique::query()->where('facture_id', $facture->id)->whereIn('statut', self::TTN_RECUE)->exists()) {
            return __('factures.suppression.refus.ttn', $n);
        }
        if (Relance::query()->where('facture_id', $facture->id)->where('statut', '!=', StatutRelance::Echec->value)->exists()) {
            return __('factures.suppression.refus.relancee', $n);
        }
        if (PaiementEnLigne::query()->withoutGlobalScopes()->where('facture_id', $facture->id)
            ->whereIn('statut', [PaiementEnLigne::PAYE, PaiementEnLigne::A_VERIFIER])->exists()) {
            return __('factures.suppression.refus.paiement_en_ligne', $n);
        }
        $carnets = Carnet::query()->withoutGlobalScopes()->where('facture_id', $facture->id)->pluck('id');
        if (Carnet::query()->withoutGlobalScopes()->whereIn('id', $carnets)->whereNotNull('active_le')->exists()
            || CarnetPassage::query()->withoutGlobalScopes()->whereIn('carnet_id', $carnets)->whereNull('annule_le')->exists()) {
            return __('factures.suppression.refus.carnet', $n);
        }

        return null;
    }

    private function verifierAvoir(Avoir $avoir): ?string
    {
        $n = ['numero' => $avoir->numero];

        if ($avoir->partiel) {
            return __('factures.suppression.refus.avoir_partiel', $n);
        }
        if (! $this->numerotation->estDernier(TypeDocument::Avoir, $avoir->numero)) {
            return __('factures.suppression.refus.pas_dernier', $n);
        }
        if (FactureElectronique::query()->where('avoir_id', $avoir->id)->whereIn('statut', self::TTN_RECUE)->exists()) {
            return __('factures.suppression.refus.ttn', $n);
        }

        $facture = Facture::query()->withoutGlobalScopes()->findOrFail($avoir->facture_id);
        // Mois d'abonnement facturés de nouveau depuis l'annulation : la facture ne peut pas les reprendre.
        $mois = FactureMois::query()->where('facture_id', $facture->id)->pluck('mois');
        $pris = FactureMois::query()->where('client_id', $facture->client_id)->whereIn('mois_actif', $mois)
            ->where('facture_id', '!=', $facture->id)->with('facture:id,numero')->first();
        if ($pris !== null) {
            return __('factures.suppression.refus.mois_refactures', $n + ['mois' => $pris->mois, 'facture' => $pris->facture->numero]);
        }
        if (Consommation::query()->where('facture_annulee_id', $facture->id)->whereNotNull('facture_id')->exists()) {
            return __('factures.suppression.refus.services_refactures', $n);
        }

        return null;
    }

    /**
     * @return array{numero: string, client_id: int, net: int}
     */
    private function details(string $numero, int $clientId, int $net): array
    {
        return ['numero' => $numero, 'client_id' => $clientId, 'net' => $net];
    }
}
