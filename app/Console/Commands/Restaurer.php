<?php

namespace App\Console\Commands;

use App\Services\Sauvegardes\BaseDeDonnees;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Restauration d'une archive de sauvegarde, sur le serveur uniquement (jamais depuis
 * l'interface) : l'application passe en maintenance, la base est remplacée par celle de
 * l'archive et les fichiers déposés aussi ; les fichiers actuels sont mis de côté.
 */
class Restaurer extends Command
{
    protected $signature = 'citywork:restaurer
        {archive : chemin du fichier citywork-AAAAMMJJ-HHMMSS.zip}
        {--mot-de-passe= : mot de passe des archives (demandé s’il manque)}
        {--sans-fichiers : restaurer la base seulement}
        {--force : ne pas demander de confirmation}';

    protected $description = 'Restaure une archive de sauvegarde (base et fichiers) — remplace les données actuelles';

    public function handle(BaseDeDonnees $base): int
    {
        $archive = (string) $this->argument('archive');
        if (! is_file($archive)) {
            $this->error(__('sauvegardes.restaurer.absente', ['archive' => $archive]));

            return self::FAILURE;
        }
        $motDePasse = (string) ($this->option('mot-de-passe') ?? $this->secret(__('sauvegardes.restaurer.mot_de_passe')));

        $zip = new ZipArchive;
        if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
            $this->error(__('sauvegardes.errors.archive_illisible'));

            return self::FAILURE;
        }
        $zip->setPassword($motDePasse);
        $manifeste = json_decode((string) $zip->getFromName('manifest.json'), true);
        if (! is_array($manifeste) || ($manifeste['application'] ?? null) !== 'CITYWORK') {
            $zip->close();
            $this->error(__('sauvegardes.restaurer.mot_de_passe_faux'));

            return self::FAILURE;
        }

        $this->info(__('sauvegardes.restaurer.resume', [
            'date' => (string) ($manifeste['date'] ?? '?'), 'tables' => (int) ($manifeste['tables'] ?? 0), 'fichiers' => (int) ($manifeste['fichiers'] ?? 0),
        ]));
        if (! $this->option('force') && ! $this->confirm(__('sauvegardes.restaurer.confirmer', ['base' => (string) config('database.connections.'.config('database.default').'.database')]))) {
            $zip->close();

            return self::FAILURE;
        }

        $travail = storage_path('app/restauration-'.Str::random(8));
        Artisan::call('down', ['--retry' => 60]);
        try {
            File::ensureDirectoryExists($travail, 0700);
            if (! $zip->extractTo($travail)) {
                throw new \RuntimeException(__('sauvegardes.errors.archive_illisible'));
            }
            $zip->close();

            $this->line(__('sauvegardes.restaurer.base'));
            $base->importer($travail.'/base.sql');

            if (! $this->option('sans-fichiers') && is_dir($travail.'/fichiers')) {
                $this->line(__('sauvegardes.restaurer.fichiers'));
                $cote = storage_path('app/avant-restauration-'.now()->format('Ymd-His'));
                foreach (['private', 'public'] as $disque) {
                    $source = $travail.'/fichiers/'.$disque;
                    $cible = storage_path('app/'.$disque);
                    if (! is_dir($source)) {
                        continue;
                    }
                    // Les fichiers actuels sont mis de côté, sauf les archives de sauvegarde.
                    File::ensureDirectoryExists($cote.'/'.$disque);
                    foreach (File::directories($cible) as $d) {
                        if (basename($d) !== 'sauvegardes') {
                            File::moveDirectory($d, $cote.'/'.$disque.'/'.basename($d));
                        }
                    }
                    foreach (File::files($cible) as $f) {
                        if ($f->getFilename() !== '.gitignore') {
                            File::move($f->getPathname(), $cote.'/'.$disque.'/'.$f->getFilename());
                        }
                    }
                    File::copyDirectory($source, $cible);
                }
                $this->line(__('sauvegardes.restaurer.cote', ['dossier' => $cote]));
            }

            $cle = is_file($travail.'/cle-application.txt') && preg_match('/APP_KEY=(\S+)/', (string) file_get_contents($travail.'/cle-application.txt'), $m) === 1 ? $m[1] : null;
            if ($cle !== null && $cle !== config('app.key')) {
                $this->warn(__('sauvegardes.restaurer.cle_differente', ['cle' => $cle]));
            }

            Artisan::call('optimize:clear');
            $this->info(__('sauvegardes.restaurer.termine'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            File::deleteDirectory($travail);
            Artisan::call('up');
        }

        return self::SUCCESS;
    }
}
