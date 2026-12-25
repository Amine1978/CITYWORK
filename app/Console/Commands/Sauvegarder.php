<?php

namespace App\Console\Commands;

use App\Models\Sauvegarde;
use App\Services\Sauvegardes\Sauvegardes;
use DomainException;
use Illuminate\Console\Command;

/**
 * Sauvegarde : --auto (planificateur, toutes les 15 minutes) ne sauvegarde que si
 * l'échéance réglée est passée ; sans option, sauvegarde aussitôt.
 */
class Sauvegarder extends Command
{
    protected $signature = 'citywork:sauvegarder {--auto : seulement si la sauvegarde automatique est due}';

    protected $description = 'Sauvegarde la base et les fichiers (archive chiffrée) et la copie vers les destinations';

    public function handle(Sauvegardes $sauvegardes): int
    {
        if ($this->option('auto') && ! $sauvegardes->automatiqueDue()) {
            return self::SUCCESS;
        }

        try {
            $s = $sauvegardes->lancer($this->option('auto') ? 'automatique' : 'manuelle');
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($s->statut !== Sauvegarde::REUSSIE) {
            $this->error(__('sauvegardes.command.failed', ['message' => $s->message]));

            return self::FAILURE;
        }
        $this->info(__('sauvegardes.command.done', ['fichier' => $s->fichier, 'taille' => $s->tailleLisible()]));
        foreach ($s->copies()->with('destination')->get() as $c) {
            $this->line('  '.$c->destination->nom.' : '.__('sauvegardes.copies.'.$c->statut).($c->message ? ' ('.$c->message.')' : ''));
        }

        return self::SUCCESS;
    }
}
