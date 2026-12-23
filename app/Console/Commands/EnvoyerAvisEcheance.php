<?php

namespace App\Console\Commands;

use App\Services\AvisEcheances;
use App\Support\Fmt;
use Illuminate\Console\Command;

/**
 * Avis d'échéance automatiques : à partir de N jours avant le mois suivant, émet et envoie
 * les avis de ce mois (réglage de la fiche du centre).
 */
class EnvoyerAvisEcheance extends Command
{
    protected $signature = 'citywork:avis-echeance';

    protected $description = 'Émet et envoie les avis d’échéance du mois suivant (N jours avant)';

    public function handle(AvisEcheances $avis): int
    {
        $r = $avis->automatique();
        $this->info($r['mois'] === null
            ? __('avis.command.nothing')
            : __('avis.command.done', ['mois' => Fmt::mois($r['mois']), 'emis' => $r['emis'], 'envoyes' => $r['envoyes']]));

        return self::SUCCESS;
    }
}
