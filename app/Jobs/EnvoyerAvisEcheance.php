<?php

namespace App\Jobs;

use App\Enums\EnvoiAvis;
use App\Mail\AvisEcheanceMail;
use App\Models\AvisEcheance;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envoie un avis d'échéance par e-mail (file d'attente) et met à jour son suivi d'envoi.
 */
class EnvoyerAvisEcheance implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public AvisEcheance $avis) {}

    public function handle(): void
    {
        if ($this->avis->estAnnule() || blank($this->avis->destinataire)) {
            return;
        }
        Mail::to($this->avis->destinataire)->send(new AvisEcheanceMail($this->avis));

        $this->avis->update(['envoi' => EnvoiAvis::Envoye, 'envoye_le' => now(), 'envoi_erreur' => null]);
        activity('avis')->performedOn($this->avis)->log(__('avis.log.sent', ['numero' => $this->avis->numero, 'email' => $this->avis->destinataire]));
    }

    public function failed(Throwable $e): void
    {
        $this->avis->update(['envoi' => EnvoiAvis::Echec, 'envoi_erreur' => mb_substr($e->getMessage(), 0, 250)]);
    }
}
