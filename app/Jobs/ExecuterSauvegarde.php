<?php

namespace App\Jobs;

use App\Models\Sauvegarde;
use App\Services\Sauvegardes\Sauvegardes;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sauvegarde manuelle lancée depuis l'interface (la ligne « en cours » existe déjà).
 */
class ExecuterSauvegarde implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public int $sauvegardeId) {}

    public function handle(Sauvegardes $sauvegardes): void
    {
        $s = Sauvegarde::query()->find($this->sauvegardeId);
        if ($s !== null && $s->statut === Sauvegarde::EN_COURS) {
            $sauvegardes->executer($s);
        }
    }

    public function failed(?\Throwable $e): void
    {
        Sauvegarde::query()->whereKey($this->sauvegardeId)->where('statut', Sauvegarde::EN_COURS)
            ->update(['statut' => Sauvegarde::ECHEC, 'message' => $e?->getMessage(), 'fin_le' => now()]);
    }
}
