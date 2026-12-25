<?php

namespace App\Services\Sauvegardes;

use App\Models\Sauvegarde;
use App\Models\SauvegardeCopie;
use App\Models\SauvegardeDestination;
use App\Models\SauvegardeReglage;
use App\Services\Sauvegardes\Destinations\Fabrique;
use Carbon\CarbonImmutable;
use DomainException;
use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;
use ZipArchive;

/**
 * Sauvegarde de CITYWORK : une archive ZIP chiffrée AES-256 contenant
 *  - base.sql : la base de données (export cohérent) ;
 *  - fichiers/private et fichiers/public : les fichiers déposés (dossiers de domiciliation,
 *    courrier numérisé, contrats signés, logo, relevés…) ;
 *  - cle-application.txt (si réglé) : la clé APP_KEY, sans laquelle les données chiffrées
 *    (CIN, matricules) restent illisibles après restauration ;
 *  - manifest.json : date, version, nombre de tables et de fichiers.
 *
 * L'archive est vérifiée (relecture complète avec le mot de passe), puis copiée vers les
 * destinations actives. Les anciennes archives sont supprimées selon les réglages.
 */
class Sauvegardes
{
    /** Dossiers de storage/app jamais sauvegardés (archives elles-mêmes, envois temporaires). */
    private const EXCLUS = ['private/sauvegardes', 'private/livewire-tmp', 'livewire-tmp'];

    public function __construct(private readonly BaseDeDonnees $base, private readonly Fabrique $fabrique) {}

    /**
     * Crée la ligne « en cours » (affichée aussitôt), à compléter par executer().
     */
    public function demarrer(string $declenchement, ?int $userId = null): Sauvegarde
    {
        if ($this->motDePasse() === null) {
            throw new DomainException(__('sauvegardes.errors.mot_de_passe'));
        }
        if (Sauvegarde::query()->where('statut', Sauvegarde::EN_COURS)->where('created_at', '>', now()->subHours(2))->exists()) {
            throw new DomainException(__('sauvegardes.errors.en_cours'));
        }

        return Sauvegarde::query()->create([
            'declenchement' => $declenchement,
            'statut' => Sauvegarde::EN_COURS,
            'cree_par' => $userId,
            'debut_le' => now(),
        ]);
    }

    /** Sauvegarde complète, d'un seul tenant (commande planifiée). */
    public function lancer(string $declenchement, ?int $userId = null): Sauvegarde
    {
        return $this->executer($this->demarrer($declenchement, $userId));
    }

    public function executer(Sauvegarde $sauvegarde): Sauvegarde
    {
        $verrou = Cache::lock('citywork:sauvegarde', 7200);
        if (! $verrou->get()) {
            $sauvegarde->update(['statut' => Sauvegarde::ECHEC, 'message' => __('sauvegardes.errors.en_cours'), 'fin_le' => now()]);

            return $sauvegarde;
        }

        $travail = storage_path('app/private/'.Sauvegarde::DOSSIER.'/tmp-'.Str::random(12));
        try {
            $reglage = SauvegardeReglage::courant();
            $motDePasse = $this->motDePasse() ?? throw new DomainException(__('sauvegardes.errors.mot_de_passe'));
            File::ensureDirectoryExists($travail, 0700);

            $nom = 'citywork-'.CarbonImmutable::now('Africa/Tunis')->format('Ymd-His').'.zip';
            $sauvegarde->update(['fichier' => $nom]);
            $archive = $sauvegarde->chemin();

            $sql = $travail.'/base.sql';
            $tables = $this->base->exporter($sql);
            $fichiers = $this->construire($archive, $motDePasse, $sql, $reglage->inclure_cle, $tables);
            $this->verifierArchive($archive, $motDePasse);

            $sauvegarde->update([
                'statut' => Sauvegarde::REUSSIE,
                'taille' => (int) filesize($archive),
                'sha256' => (string) hash_file('sha256', $archive),
                'contenu' => ['tables' => $tables, 'fichiers' => $fichiers, 'cle' => $reglage->inclure_cle],
                'fin_le' => now(),
            ]);
        } catch (Throwable $e) {
            if ($sauvegarde->fichier !== null) {
                @unlink($sauvegarde->chemin());
            }
            $sauvegarde->update(['statut' => Sauvegarde::ECHEC, 'message' => Str::limit($e->getMessage(), 1000), 'fin_le' => now()]);
            report($e);

            return $sauvegarde;
        } finally {
            File::deleteDirectory($travail);
            $verrou->release();
        }

        foreach (SauvegardeDestination::query()->where('actif', true)->where('type', '!=', 'pc')->orderBy('id')->get() as $destination) {
            if ($destination->estConnectee()) {
                $this->copier($sauvegarde, $destination);
            }
        }
        $this->conserver();

        activity('sauvegardes')->event('created')->withProperties(['fichier' => $sauvegarde->fichier, 'taille' => $sauvegarde->taille])
            ->log(__('sauvegardes.log', ['fichier' => $sauvegarde->fichier]));

        return $sauvegarde->refresh();
    }

    /**
     * Copie l'archive vers une destination (une nouvelle tentative remplace l'échec).
     */
    public function copier(Sauvegarde $sauvegarde, SauvegardeDestination $destination): SauvegardeCopie
    {
        $copie = SauvegardeCopie::query()->firstOrNew(['sauvegarde_id' => $sauvegarde->id, 'destination_id' => $destination->id]);
        try {
            if (! $sauvegarde->disponible()) {
                throw new RuntimeException(__('sauvegardes.errors.archive_absente'));
            }
            $id = $this->fabrique->pour($destination)->envoyer($sauvegarde->chemin(), (string) $sauvegarde->fichier);
            $copie->fill(['statut' => 'envoyee', 'id_distant' => $id, 'message' => null, 'envoyee_le' => now()])->save();
            $destination->update(['derniere_copie_le' => now(), 'dernier_statut' => 'ok', 'dernier_message' => null]);
        } catch (Throwable $e) {
            $message = Str::limit($e->getMessage(), 480);
            $copie->fill(['statut' => 'echec', 'message' => $message])->save();
            $destination->update(['dernier_statut' => 'echec', 'dernier_message' => $message]);
        }

        return $copie;
    }

    /**
     * Conservation : archives locales au-delà du nombre réglé, copies distantes plus
     * anciennes que la durée réglée (0 : jamais supprimées).
     */
    public function conserver(): void
    {
        $reglage = SauvegardeReglage::courant();

        $reussies = Sauvegarde::query()->where('statut', Sauvegarde::REUSSIE)->orderByDesc('id')->get();
        foreach ($reussies->slice(max(1, $reglage->conservation_locale)) as $ancienne) {
            $this->supprimerLocale($ancienne);
        }

        if ($reglage->conservation_distante_jours > 0) {
            $limite = now()->subDays($reglage->conservation_distante_jours);
            $copies = SauvegardeCopie::query()->where('statut', 'envoyee')->whereNotNull('id_distant')
                ->whereHas('sauvegarde', fn ($q) => $q->where('created_at', '<', $limite))->with('destination')->get();
            foreach ($copies as $copie) {
                try {
                    $this->fabrique->pour($copie->destination)->supprimer((string) $copie->id_distant);
                    $copie->update(['statut' => 'supprimee', 'message' => null]);
                } catch (Throwable $e) {
                    $copie->update(['message' => Str::limit($e->getMessage(), 480)]);
                }
            }
        }
    }

    /** Supprime l'archive du serveur ; la ligne reste dans l'historique. */
    public function supprimerLocale(Sauvegarde $sauvegarde): void
    {
        if ($sauvegarde->fichier !== null) {
            @unlink($sauvegarde->chemin());
        }
        $sauvegarde->update(['statut' => Sauvegarde::SUPPRIMEE]);
    }

    /** La sauvegarde automatique est-elle due (échéance passée, pas encore faite) ? */
    public function automatiqueDue(?CarbonImmutable $maintenant = null): bool
    {
        $echeance = SauvegardeReglage::courant()->derniereEcheance($maintenant ?? CarbonImmutable::now());

        return $echeance !== null && $this->motDePasse() !== null
            && ! Sauvegarde::query()->where('declenchement', 'automatique')->where('created_at', '>=', $echeance)->exists();
    }

    /**
     * Relit toute l'archive avec le mot de passe (contrôle CRC de chaque fichier).
     */
    public function verifierArchive(string $archive, string $motDePasse): void
    {
        $zip = new ZipArchive;
        if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException(__('sauvegardes.errors.archive_illisible'));
        }
        try {
            $zip->setPassword($motDePasse);
            if ($zip->locateName('manifest.json') === false || $zip->locateName('base.sql') === false) {
                throw new RuntimeException(__('sauvegardes.errors.archive_incomplete'));
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $flux = $zip->getStreamIndex($i);
                if ($flux === false) {
                    throw new RuntimeException(__('sauvegardes.errors.archive_illisible'));
                }
                while (! feof($flux)) {
                    if (fread($flux, 1 << 20) === false) {
                        throw new RuntimeException(__('sauvegardes.errors.archive_illisible'));
                    }
                }
                fclose($flux);
                if ($zip->status !== ZipArchive::ER_OK) {
                    throw new RuntimeException(__('sauvegardes.errors.archive_illisible'));
                }
            }
        } finally {
            $zip->close();
        }
    }

    public function motDePasse(): ?string
    {
        $m = SauvegardeReglage::courant()->mot_de_passe;

        return is_string($m) && $m !== '' ? $m : null;
    }

    /**
     * Écrit l'archive chiffrée et renvoie le nombre de fichiers déposés inclus.
     */
    private function construire(string $archive, string $motDePasse, string $sql, bool $inclureCle, int $tables): int
    {
        $zip = new ZipArchive;
        if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException(__('sauvegardes.errors.ecriture', ['dossier' => dirname($archive)]));
        }
        $chiffrer = function (string $nom) use ($zip, $motDePasse) {
            $zip->setEncryptionName($nom, ZipArchive::EM_AES_256, $motDePasse);
        };

        $zip->addFile($sql, 'base.sql');
        $chiffrer('base.sql');

        $fichiers = 0;
        $racine = storage_path('app');
        foreach (['private', 'public'] as $disque) {
            $dossier = $racine.DIRECTORY_SEPARATOR.$disque;
            if (! is_dir($dossier)) {
                continue;
            }
            $iterateur = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS));
            /** @var SplFileInfo $f */
            foreach ($iterateur as $f) {
                $relatif = str_replace('\\', '/', substr($f->getPathname(), strlen($racine) + 1));
                if (! $f->isFile() || $this->exclu($relatif) || $f->getFilename() === '.gitignore') {
                    continue;
                }
                $zip->addFile($f->getPathname(), 'fichiers/'.$relatif);
                $chiffrer('fichiers/'.$relatif);
                $fichiers++;
            }
        }

        if ($inclureCle) {
            $zip->addFromString('cle-application.txt', __('sauvegardes.cle_fichier')."\n\nAPP_KEY=".config('app.key')."\n");
            $chiffrer('cle-application.txt');
        }

        $zip->addFromString('manifest.json', (string) json_encode([
            'application' => 'CITYWORK',
            'date' => now()->toIso8601String(),
            'version' => is_file(base_path('REVISION')) ? trim((string) file_get_contents(base_path('REVISION'))) : null,
            'base' => config('database.connections.'.config('database.default').'.database'),
            'tables' => $tables,
            'fichiers' => $fichiers,
            'cle_incluse' => $inclureCle,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $chiffrer('manifest.json');

        if (! $zip->close()) {
            throw new RuntimeException(__('sauvegardes.errors.ecriture', ['dossier' => dirname($archive)]));
        }

        return $fichiers;
    }

    private function exclu(string $relatif): bool
    {
        foreach (self::EXCLUS as $exclu) {
            if ($relatif === $exclu || str_starts_with($relatif, $exclu.'/')) {
                return true;
            }
        }

        return false;
    }
}
