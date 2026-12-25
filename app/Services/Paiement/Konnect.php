<?php

namespace App\Services\Paiement;

use App\Models\PaiementEnLigne;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Konnect (konnect.network) : cartes bancaires, wallet Konnect, e-DINAR.
 * init-payment renvoie payUrl et paymentRef ; l'état se lit sur /payments/{paymentRef}.
 * Montants en millimes pour le dinar.
 */
class Konnect implements Prestataire
{
    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return (array) config('citywork.paiement.konnect');
    }

    public function initier(PaiementEnLigne $paiement, array $contexte): Initiation
    {
        $c = $this->config();
        [$prenom, $nom] = array_pad(explode(' ', trim($contexte['nom']), 2), 2, '');
        $r = Http::withHeaders(['x-api-key' => (string) $c['api_key']])->acceptJson()->timeout(20)
            ->post(rtrim((string) $c['url'], '/').'/payments/init-payment', array_filter([
                'receiverWalletId' => $c['wallet_id'],
                'token' => 'TND',
                'amount' => $paiement->montant->millimes,
                'type' => 'immediate',
                'description' => mb_substr($contexte['description'], 0, 280),
                'acceptedPaymentMethods' => $c['moyens'],
                'lifespan' => 60,
                'checkoutForm' => false,
                'addPaymentFeesToAmount' => false,
                'firstName' => $prenom ?: null,
                'lastName' => $nom ?: null,
                'phoneNumber' => $contexte['telephone'],
                'email' => $contexte['email'],
                'orderId' => $paiement->uuid,
                'webhook' => $contexte['webhook'],
                'silentWebhook' => true,
                'successUrl' => $contexte['retour'],
                'failUrl' => $contexte['retour'],
                'theme' => 'light',
            ], fn ($v) => $v !== null));

        if (! $r->successful() || ! $r->json('payUrl')) {
            throw new RuntimeException('Konnect : HTTP '.$r->status().' '.mb_substr($r->body(), 0, 300));
        }

        return new Initiation((string) $r->json('payUrl'), (string) $r->json('paymentRef'));
    }

    public function verifier(PaiementEnLigne $paiement): Verification
    {
        $c = $this->config();
        $r = Http::withHeaders(['x-api-key' => (string) $c['api_key']])->acceptJson()->timeout(20)
            ->get(rtrim((string) $c['url'], '/').'/payments/'.rawurlencode((string) $paiement->reference_prestataire));
        if (! $r->successful()) {
            return new Verification(Verification::EN_ATTENTE, null, null, 'Konnect : HTTP '.$r->status());
        }
        $statut = (string) $r->json('payment.status');
        $transaction = collect((array) $r->json('payment.transactions'))->firstWhere('status', 'success');

        return match ($statut) {
            'completed' => new Verification(Verification::PAYE, (int) ($r->json('payment.reachedAmount') ?? $r->json('payment.amount')),
                is_array($transaction) ? (string) ($transaction['method'] ?? $transaction['type'] ?? '') ?: null : null),
            'pending' => new Verification(Verification::EN_ATTENTE),
            default => new Verification(Verification::ECHOUE, null, null, 'Konnect : '.$statut),
        };
    }

    public function pret(): bool
    {
        $c = $this->config();

        return filled($c['api_key']) && filled($c['wallet_id']);
    }
}
