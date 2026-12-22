<?php

namespace App\Jobs;

use App\Enums\StatutRelance;
use App\Mail\RelanceMail;
use App\Models\Relance;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envoie une relance par e-mail (file d'attente) et met à jour le journal des envois.
 */
class EnvoyerRelance implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public Relance $relance) {}

    public function handle(): void
    {
        Mail::to($this->relance->destinataire)->send(new RelanceMail($this->relance));

        $this->relance->update(['statut' => StatutRelance::Envoyee, 'envoyee_le' => now(), 'erreur' => null]);
    }

    public function failed(Throwable $e): void
    {
        $this->relance->update(['statut' => StatutRelance::Echec, 'erreur' => mb_substr($e->getMessage(), 0, 250)]);
    }
}
