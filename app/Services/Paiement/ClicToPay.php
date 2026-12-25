<?php

namespace App\Services\Paiement;

use App\Models\PaiementEnLigne;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * ClicToPay (SMT) : register.do crée la commande (orderId, formUrl) ;
 * getOrderStatusExtended.do donne orderStatus (2 = payée ; 3, 4, 6 = refusée ou annulée).
 * Montants en millimes, devise 788 (dinar tunisien). Pas de webhook : l'état est lu au
 * retour du client et par la vérification périodique.
 */
class ClicToPay implements Prestataire
{
    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return (array) config('citywork.paiement.clictopay');
    }

    public function initier(PaiementEnLigne $paiement, array $contexte): Initiation
    {
        $c = $this->config();
        $r = Http::asForm()->acceptJson()->timeout(20)->post(rtrim((string) $c['url'], '/').'/register.do', [
            'userName' => $c['utilisateur'],
            'password' => $c['mot_de_passe'],
            'orderNumber' => 'CW'.$paiement->id.'-'.strtoupper(substr($paiement->uuid, 0, 6)),
            'amount' => $paiement->montant->millimes,
            'currency' => '788',
            'returnUrl' => $contexte['retour'],
            'failUrl' => $contexte['retour'],
            'language' => 'fr',
            'description' => mb_substr($contexte['description'], 0, 99),
        ]);

        if (! $r->successful() || ! $r->json('formUrl') || (int) $r->json('errorCode', 0) !== 0) {
            throw new RuntimeException('ClicToPay : '.($r->json('errorMessage') ?? 'HTTP '.$r->status()));
        }

        return new Initiation((string) $r->json('formUrl'), (string) $r->json('orderId'));
    }

    public function verifier(PaiementEnLigne $paiement): Verification
    {
        $c = $this->config();
        $r = Http::asForm()->acceptJson()->timeout(20)->post(rtrim((string) $c['url'], '/').'/getOrderStatusExtended.do', [
            'userName' => $c['utilisateur'],
            'password' => $c['mot_de_passe'],
            'orderId' => $paiement->reference_prestataire,
            'language' => 'fr',
        ]);
        if (! $r->successful()) {
            return new Verification(Verification::EN_ATTENTE, null, null, 'ClicToPay : HTTP '.$r->status());
        }

        return match ((int) $r->json('orderStatus', -1)) {
            2 => new Verification(Verification::PAYE, (int) $r->json('amount'), 'carte'),
            3, 4, 6 => new Verification(Verification::ECHOUE, null, null, 'ClicToPay : '.($r->json('actionCodeDescription') ?: $r->json('orderStatus'))),
            default => new Verification(Verification::EN_ATTENTE),
        };
    }

    public function pret(): bool
    {
        $c = $this->config();

        return filled($c['utilisateur']) && filled($c['mot_de_passe']);
    }
}
