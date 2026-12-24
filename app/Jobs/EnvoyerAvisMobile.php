<?php

namespace App\Jobs;

use App\Models\EnvoiNotification;
use App\Services\Mobile\Messager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Envoie un avis par SMS ou WhatsApp et inscrit le résultat au journal des envois.
 */
class EnvoyerAvisMobile implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(
        public ?int $clientId,
        public ?int $courrierId,
        public string $canal,
        public string $numero,
        public string $message,
    ) {}

    public function handle(Messager $messager): void
    {
        $r = $messager->envoyer($this->canal, $this->numero, $this->message);
        EnvoiNotification::query()->create([
            'client_id' => $this->clientId, 'courrier_id' => $this->courrierId, 'canal' => $this->canal,
            'fournisseur' => $messager->fournisseur($this->canal), 'destinataire' => $this->numero, 'message' => $this->message,
            'statut' => $r->statut, 'reference' => $r->reference ? mb_substr($r->reference, 0, 120) : null, 'erreur' => $r->erreur,
        ]);
    }
}
