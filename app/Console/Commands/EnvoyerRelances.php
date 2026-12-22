<?php

namespace App\Console\Commands;

use App\Services\Relances;
use Illuminate\Console\Command;

/**
 * Relance automatiquement les factures en retard (niveau suivant de chacune).
 */
class EnvoyerRelances extends Command
{
    protected $signature = 'citywork:relances {--dry-run : Liste les factures à relancer sans rien envoyer}';

    protected $description = 'Envoie les relances des factures impayées en retard';

    public function handle(Relances $relances): int
    {
        if ($this->option('dry-run')) {
            $factures = $relances->aRelancerAutomatiquement();
            $this->table(['Facture', 'Client', 'Reste', 'Niveau'], $factures->map(fn ($f) => [
                $f->numero, $f->client->raison_sociale, $f->reste()->format(), $relances->niveau($f)->label(),
            ])->all());
            $this->info(trans_choice('relances.command.dry_run', $factures->count(), ['count' => $factures->count()]));

            return self::SUCCESS;
        }

        $r = $relances->relancerAutomatiquement();
        $this->info(trans_choice('relances.command.sent', $r['envoyees'], ['count' => $r['envoyees']]));
        if ($r['erreurs'] > 0) {
            $this->warn(trans_choice('relances.command.errors', $r['erreurs'], ['count' => $r['erreurs']]));
        }

        return self::SUCCESS;
    }
}
