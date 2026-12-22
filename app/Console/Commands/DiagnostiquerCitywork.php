<?php

namespace App\Console\Commands;

use App\Services\Exploitation\Diagnostic;
use Illuminate\Console\Command;

/**
 * Vérifie l'état du serveur : configuration, base, Redis, file d'attente, planificateur,
 * e-mails, stockage et sauvegardes. Code de sortie 1 s'il y a une erreur.
 */
class DiagnostiquerCitywork extends Command
{
    protected $signature = 'citywork:diagnostic';

    protected $description = 'Vérifie la configuration et les services du serveur CITYWORK';

    public function handle(Diagnostic $diagnostic): int
    {
        $controles = $diagnostic->verifier();
        $symboles = ['ok' => '<fg=green>✔ OK</>', 'alerte' => '<fg=yellow>! '.__('exploitation.diagnostic.warning').'</>', 'erreur' => '<fg=red>✖ '.__('exploitation.diagnostic.error').'</>'];
        foreach ($controles as $c) {
            $this->components->twoColumnDetail($c['controle'].' <fg=gray>'.$c['detail'].'</>', $symboles[$c['statut']]);
        }
        $this->newLine();

        if (Diagnostic::aDesErreurs($controles)) {
            $this->components->error(__('exploitation.diagnostic.failed'));

            return self::FAILURE;
        }
        $this->components->info(__('exploitation.diagnostic.passed'));

        return self::SUCCESS;
    }
}
