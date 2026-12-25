<?php

namespace App\Services\Sauvegardes;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * mysqldump / mysql : export cohérent sans verrou (--single-transaction). Les identifiants
 * passent par un fichier d'options temporaire, jamais par la ligne de commande.
 */
class MysqlBase implements BaseDeDonnees
{
    public function exporter(string $fichier): int
    {
        $base = $this->base();
        $this->executer([
            (string) (config('citywork.sauvegardes.mysqldump') ?: 'mysqldump'),
            '--single-transaction', '--quick', '--no-tablespaces', '--skip-lock-tables',
            '--default-character-set=utf8mb4', '--result-file='.$fichier, $base,
        ]);

        if (! is_file($fichier) || filesize($fichier) === 0) {
            throw new RuntimeException(__('sauvegardes.errors.dump_vide'));
        }

        return count(DB::select('SHOW FULL TABLES WHERE Table_type = ?', ['BASE TABLE']));
    }

    public function importer(string $fichier): void
    {
        $entree = fopen($fichier, 'rb');
        if ($entree === false) {
            throw new RuntimeException(__('sauvegardes.errors.lecture', ['fichier' => $fichier]));
        }
        try {
            $this->executer([
                (string) (config('citywork.sauvegardes.mysql') ?: 'mysql'),
                '--default-character-set=utf8mb4', $this->base(),
            ], $entree);
        } finally {
            fclose($entree);
        }
    }

    private function base(): string
    {
        return (string) config('database.connections.'.config('database.default').'.database');
    }

    /**
     * Fichier d'options MySQL temporaire (hôte, port, utilisateur, mot de passe), supprimé
     * dès la fin de la commande.
     */
    private function options(): string
    {
        $c = config('database.connections.'.config('database.default'));
        $chemin = tempnam(sys_get_temp_dir(), 'cwmy');
        $echapper = fn (mixed $v) => '"'.addcslashes((string) $v, '"\\').'"';
        file_put_contents($chemin, "[client]\n"
            .'host='.$echapper($c['host'] ?? '127.0.0.1')."\n"
            .'port='.(int) ($c['port'] ?? 3306)."\n"
            .'user='.$echapper($c['username'] ?? '')."\n"
            .'password='.$echapper($c['password'] ?? '')."\n");
        @chmod($chemin, 0600);

        return $chemin;
    }

    /**
     * @param  list<string>  $commande
     * @param  resource|null  $entree
     */
    private function executer(array $commande, $entree = null): void
    {
        $options = $this->options();
        array_splice($commande, 1, 0, ['--defaults-extra-file='.$options]);
        try {
            $process = new Process($commande, null, null, $entree, 3600);
            $process->run();
        } finally {
            @unlink($options);
        }
        if (! $process->isSuccessful()) {
            throw new RuntimeException(__('sauvegardes.errors.commande', [
                'commande' => basename($commande[0]),
                'message' => trim($process->getErrorOutput()) ?: trim($process->getOutput()),
            ]));
        }
    }
}
