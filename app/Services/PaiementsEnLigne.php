<?php

namespace App\Services;

use App\Actions\Facturation\EnregistrerReglement;
use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\ModeReglement;
use App\Enums\StatutAvis;
use App\Models\AvisEcheance;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\PaiementEnLigne;
use App\Models\User;
use App\Services\Paiement\ClicToPay;
use App\Services\Paiement\Flouci;
use App\Services\Paiement\Konnect;
use App\Services\Paiement\Prestataire;
use App\Services\Paiement\Simulation;
use App\Services\Paiement\Verification;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * Paiement en ligne des factures, mémoires de règlement et avis d'échéance.
 *
 * Le client paie toujours le reste exact (pas de paiement partiel en ligne). Le paiement
 * n'est tenu pour acquis qu'après vérification auprès du prestataire ; un règlement
 * « Paiement en ligne » est alors créé, comme une saisie manuelle. Un avis d'échéance
 * sans pièce devient d'abord un mémoire (ou une facture), au moment du paiement confirmé.
 */
class PaiementsEnLigne
{
    public const PRESTATAIRES = ['simulation', 'konnect', 'flouci', 'clictopay'];

    public function __construct(
        private readonly EnregistrerReglement $regler,
        private readonly FacturerAbonnements $facturer,
    ) {}

    public function actif(): bool
    {
        return (bool) config('citywork.paiement.actif') && ! $this->simulationInterdite();
    }

    /** En production, la page de paiement fictive solderait de vraies factures sans encaissement. */
    public function simulationInterdite(): bool
    {
        return app()->isProduction() && $this->nomPrestataire() === 'simulation';
    }

    public function lienDansEmails(): bool
    {
        return $this->actif() && (bool) config('citywork.paiement.lien_emails');
    }

    public function nomPrestataire(): string
    {
        $p = (string) config('citywork.paiement.prestataire', 'simulation');

        return in_array($p, self::PRESTATAIRES, true) ? $p : 'simulation';
    }

    public function prestataire(?string $nom = null): Prestataire
    {
        return match ($nom ?? $this->nomPrestataire()) {
            'konnect' => app(Konnect::class),
            'flouci' => app(Flouci::class),
            'clictopay' => app(ClicToPay::class),
            default => app(Simulation::class),
        };
    }

    /** Pièce existante (mémoire ou facture) du mois d'un avis. */
    public function pieceDeLAvis(AvisEcheance $avis): ?Facture
    {
        return $this->facturer->pieceDuMois($avis->client()->withoutGlobalScopes()->firstOrFail(), CarbonImmutable::parse($avis->mois.'-01'));
    }

    /**
     * Montant à payer en ligne, ou null si la pièce n'est pas payable.
     */
    public function montantDu(Facture|AvisEcheance $cible): ?Money
    {
        if ($cible instanceof AvisEcheance) {
            if ($cible->statut !== StatutAvis::Emis || $cible->contrat_id === null) {
                return null;
            }
            $piece = $this->pieceDeLAvis($cible);

            return $piece ? $this->montantDu($piece) : ($cible->net->isPositive() ? $cible->net : null);
        }

        $reste = $cible->reste();

        return $cible->statut->estOuverte() && $reste->isPositive() ? $reste : null;
    }

    public function payable(Facture|AvisEcheance $cible): bool
    {
        return $this->actif() && $this->montantDu($cible) !== null;
    }

    /** Lien signé, sans connexion, valable N jours. */
    public function lien(Facture|AvisEcheance $cible): string
    {
        return URL::temporarySignedRoute('paiement.lien',
            now()->addDays((int) config('citywork.paiement.validite_lien_jours', 30)),
            ['type' => $cible instanceof Facture ? 'facture' : 'avis', 'id' => $cible->id]);
    }

    /**
     * Ouvre une session de paiement chez le prestataire.
     *
     * @return array{0: PaiementEnLigne, 1: string} paiement et URL de la page de paiement
     */
    public function initier(Facture|AvisEcheance $cible, ?User $par = null, ?string $ip = null): array
    {
        if (! $this->actif()) {
            throw new DomainException(__('paiements.errors.inactive'));
        }
        // Avis déjà converti en pièce : on paie la pièce.
        if ($cible instanceof AvisEcheance && ($piece = $this->pieceDeLAvis($cible))) {
            $cible = $piece;
        }
        $montant = $this->montantDu($cible);
        if ($montant === null) {
            throw new DomainException(__('paiements.errors.not_payable'));
        }

        $nom = $this->nomPrestataire();
        $paiement = PaiementEnLigne::query()->create([
            'uuid' => (string) Str::uuid(),
            'client_id' => $cible->client_id,
            'facture_id' => $cible instanceof Facture ? $cible->id : null,
            'avis_echeance_id' => $cible instanceof AvisEcheance ? $cible->id : null,
            'prestataire' => $nom,
            'montant' => $montant,
            'initie_par' => $par?->id,
            'ip' => $ip,
        ]);

        $snapshot = (array) $cible->client_snapshot;
        try {
            $init = $this->prestataire($nom)->initier($paiement, [
                'retour' => route('paiement.retour', $paiement),
                'webhook' => route('paiement.webhook', $nom),
                'description' => __('paiements.description', ['numero' => $cible->numero, 'centre' => (string) config('app.name')]),
                'nom' => (string) ($snapshot['contact'] ?? $snapshot['raison_sociale'] ?? ''),
                'email' => $snapshot['email'] ?? null,
                'telephone' => $snapshot['telephone'] ?? null,
            ]);
        } catch (Throwable $e) {
            Log::warning('Paiement en ligne : initialisation refusée', ['paiement' => $paiement->uuid, 'erreur' => $e->getMessage()]);
            $paiement->update(['statut' => PaiementEnLigne::ECHOUE, 'message' => mb_substr($e->getMessage(), 0, 500)]);
            throw new DomainException(__('paiements.errors.provider'));
        }
        $paiement->update(['reference_prestataire' => mb_substr($init->reference, 0, 120)]);

        return [$paiement, $init->url];
    }

    /**
     * Interroge le prestataire et, si le paiement est acquis, enregistre le règlement.
     * Idempotent : un paiement déjà traité n'est pas compté deux fois.
     */
    public function confirmer(PaiementEnLigne $paiement): PaiementEnLigne
    {
        if (! $paiement->estEnAttente() || $paiement->reference_prestataire === null) {
            return $paiement;
        }
        $v = $this->prestataire($paiement->prestataire)->verifier($paiement);

        return match ($v->statut) {
            Verification::PAYE => $this->finaliser($paiement, $v),
            Verification::ECHOUE => tap($paiement)->update(['statut' => PaiementEnLigne::ECHOUE, 'message' => $v->message]),
            default => $paiement,
        };
    }

    private function finaliser(PaiementEnLigne $paiement, Verification $v): PaiementEnLigne
    {
        return DB::transaction(function () use ($paiement, $v) {
            $paiement = PaiementEnLigne::query()->withoutGlobalScopes()->whereKey($paiement->id)->lockForUpdate()->firstOrFail();
            if (! $paiement->estEnAttente()) {
                return $paiement;
            }

            $encaisse = Money::ofMillimes($v->montant ?? $paiement->montant->millimes);
            $facture = $this->pieceAPayer($paiement);
            $reste = $facture->statut->estOuverte() ? $facture->reste() : Money::zero();
            $regle = $encaisse->greaterThan($reste) ? $reste : $encaisse;
            $anomalies = [];
            if (! $encaisse->equals($paiement->montant)) {
                $anomalies[] = __('paiements.anomalies.amount', ['encaisse' => $encaisse->format(), 'attendu' => $paiement->montant->format()]);
            }
            if ($encaisse->greaterThan($reste)) {
                $anomalies[] = __('paiements.anomalies.overpaid', ['montant' => $encaisse->minus($reste)->format(), 'numero' => $facture->numero]);
            }

            $reglement = $regle->isPositive() ? $this->regler->handle($facture, [
                'date' => CarbonImmutable::today(),
                'mode' => ModeReglement::EnLigne,
                'montant' => $regle,
                'reference' => mb_substr(__('paiements.providers.'.$paiement->prestataire).' '.$paiement->reference_prestataire, 0, 60),
                'source' => 'en_ligne',
            ]) : null;

            $paiement->update([
                'facture_id' => $facture->id,
                'statut' => $anomalies === [] ? PaiementEnLigne::PAYE : PaiementEnLigne::A_VERIFIER,
                'message' => $anomalies === [] ? null : mb_substr(implode(' ', $anomalies), 0, 500),
                'moyen' => $v->moyen ? mb_substr($v->moyen, 0, 30) : null,
                'frais' => $this->frais($encaisse),
                'reglement_id' => $reglement?->id,
                'paye_le' => now(),
            ]);

            return $paiement;
        });
    }

    /** Facture à régler ; pour un avis, la pièce du mois, créée si besoin. */
    private function pieceAPayer(PaiementEnLigne $paiement): Facture
    {
        if ($paiement->facture_id !== null) {
            return Facture::query()->withoutGlobalScopes()->findOrFail($paiement->facture_id);
        }
        $avis = AvisEcheance::query()->withoutGlobalScopes()->findOrFail((int) $paiement->avis_echeance_id);
        if ($piece = $this->pieceDeLAvis($avis)) {
            return $piece;
        }
        $contrat = Contrat::query()->withoutGlobalScopes()->findOrFail((int) $avis->contrat_id);

        return $this->facturer->facturer($contrat, CarbonImmutable::parse($avis->mois.'-01'));
    }

    /** Frais estimés du prestataire, à la charge du centre. */
    public function frais(Money $montant): Money
    {
        $pourcent = (int) config('citywork.paiement.frais.pourcent', 0);
        $fixe = (int) config('citywork.paiement.frais.fixe', 0);
        if ($pourcent <= 0 && $fixe <= 0) {
            return Money::zero();
        }

        return $montant->percent(max(0, $pourcent))->plus(Money::ofMillimes(max(0, $fixe)));
    }

    /**
     * Vérification périodique : paiements restés en attente (client parti avant le retour,
     * webhook perdu). Au-delà de 2 jours sans réponse, le paiement est abandonné.
     *
     * @return array{verifies: int, payes: int, abandonnes: int}
     */
    public function verifierEnAttente(): array
    {
        $stats = ['verifies' => 0, 'payes' => 0, 'abandonnes' => 0];
        PaiementEnLigne::query()->withoutGlobalScopes()->where('statut', PaiementEnLigne::EN_ATTENTE)
            ->where('created_at', '<=', now()->subMinutes(5))->orderBy('id')
            ->each(function (PaiementEnLigne $p) use (&$stats) {
                $stats['verifies']++;
                try {
                    $p = $this->confirmer($p);
                } catch (Throwable $e) {
                    Log::warning('Paiement en ligne : vérification impossible', ['paiement' => $p->uuid, 'erreur' => $e->getMessage()]);
                }
                if ($p->estPaye() || $p->statut === PaiementEnLigne::A_VERIFIER) {
                    $stats['payes']++;
                } elseif ($p->estEnAttente() && $p->created_at->lessThan(now()->subDays(2))) {
                    $p->update(['statut' => PaiementEnLigne::ECHOUE, 'message' => __('paiements.expired')]);
                    $stats['abandonnes']++;
                }
            });

        return $stats;
    }
}
