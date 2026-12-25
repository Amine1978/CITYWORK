<?php

namespace App\Services\Paiement;

use App\Models\PaiementEnLigne;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Flouci (API v2) : en-tête « Authorization: Bearer clé publique:clé privée ».
 * generate_payment renvoie result.link et result.payment_id ; verify_payment donne
 * success et result.status (SUCCESS, PENDING, EXPIRED, FAILURE…). Montants en millimes.
 */
class Flouci implements Prestataire
{
    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return (array) config('citywork.paiement.flouci');
    }

    private function jeton(): string
    {
        $c = $this->config();

        return $c['public'].':'.$c['private'];
    }

    public function initier(PaiementEnLigne $paiement, array $contexte): Initiation
    {
        $c = $this->config();
        $r = Http::withToken($this->jeton())->acceptJson()->timeout(20)
            ->post(rtrim((string) $c['url'], '/').'/generate_payment', [
                'amount' => (string) $paiement->montant->millimes,
                'success_link' => $contexte['retour'],
                'fail_link' => $contexte['retour'],
                'developer_tracking_id' => $paiement->uuid,
                'webhook' => $contexte['webhook'],
                'session_timeout_secs' => 1800,
                'accept_card' => (bool) $c['accept_card'],
            ]);

        if (! $r->successful() || ! $r->json('result.success')) {
            throw new RuntimeException('Flouci : HTTP '.$r->status().' '.mb_substr($r->body(), 0, 300));
        }

        return new Initiation((string) $r->json('result.link'), (string) $r->json('result.payment_id'));
    }

    public function verifier(PaiementEnLigne $paiement): Verification
    {
        $c = $this->config();
        $r = Http::withToken($this->jeton())->acceptJson()->timeout(20)
            ->get(rtrim((string) $c['url'], '/').'/verify_payment/'.rawurlencode((string) $paiement->reference_prestataire));
        if (! $r->successful() && $r->status() !== 404) {
            return new Verification(Verification::EN_ATTENTE, null, null, 'Flouci : HTTP '.$r->status());
        }
        $statut = (string) $r->json('result.status');

        return match (true) {
            $r->json('success') === true && $statut === 'SUCCESS' => new Verification(Verification::PAYE, (int) $r->json('result.amount'), $r->json('result.type') ? (string) $r->json('result.type') : null),
            $statut === 'PENDING' || $statut === '' => new Verification(Verification::EN_ATTENTE),
            default => new Verification(Verification::ECHOUE, null, null, 'Flouci : '.$statut),
        };
    }

    public function pret(): bool
    {
        $c = $this->config();

        return filled($c['public']) && filled($c['private']);
    }
}
