<?php

namespace App\Services\Sauvegardes\Destinations;

use App\Models\SauvegardeDestination;
use RuntimeException;

/**
 * SFTP, FTP et FTPS (TLS explicite) par l'extension curl de PHP : serveur distant ou
 * NAS du bureau (Synology, QNAP…).
 */
class CurlDestination implements Destination
{
    public function __construct(private readonly SauvegardeDestination $destination) {}

    public function envoyer(string $chemin, string $nom): string
    {
        $fichier = fopen($chemin, 'rb');
        if ($fichier === false) {
            throw new RuntimeException(__('sauvegardes.errors.lecture', ['fichier' => $chemin]));
        }
        try {
            $this->requete($this->url($nom), [
                CURLOPT_UPLOAD => true,
                CURLOPT_INFILE => $fichier,
                CURLOPT_INFILESIZE => (int) filesize($chemin),
                CURLOPT_FTP_CREATE_MISSING_DIRS => CURLFTP_CREATE_DIR,
            ]);
        } finally {
            fclose($fichier);
        }

        return $this->dossier().'/'.$nom;
    }

    public function supprimer(string $idDistant): void
    {
        $nom = basename($idDistant);
        $commande = $this->sftp() ? 'rm '.$this->dossier().'/'.$nom : 'DELE '.$nom;
        $this->requete($this->url(''), [CURLOPT_NOBODY => true, CURLOPT_QUOTE => [$commande]]);
    }

    public function tester(): void
    {
        $this->requete($this->url(''), [CURLOPT_DIRLISTONLY => true, CURLOPT_FTP_CREATE_MISSING_DIRS => CURLFTP_CREATE_DIR]);
    }

    private function sftp(): bool
    {
        return $this->destination->type === 'sftp';
    }

    /** Dossier distant, sans barre finale ; absolu en SFTP, relatif au compte en FTP. */
    private function dossier(): string
    {
        $d = trim(str_replace('\\', '/', $this->destination->cfg('dossier')), '/');

        return $this->sftp() ? '/'.$d : $d;
    }

    private function url(string $nom): string
    {
        $hote = $this->destination->cfg('hote');
        if ($hote === '') {
            throw new RuntimeException(__('sauvegardes.errors.config', ['champ' => __('sauvegardes.champs.hote')]));
        }
        $port = (int) $this->destination->cfg('port', $this->sftp() ? '22' : '21');
        $chemin = implode('/', array_map('rawurlencode', array_filter(explode('/', $this->dossier()), fn ($p) => $p !== '')));

        return ($this->sftp() ? 'sftp' : 'ftp').'://'.$hote.':'.$port.'/'.$chemin.($chemin !== '' ? '/' : '').rawurlencode($nom);
    }

    /**
     * @param  array<int, mixed>  $options
     */
    private function requete(string $url, array $options): void
    {
        $curl = curl_init($url);
        $commun = [
            CURLOPT_USERPWD => $this->destination->cfg('utilisateur').':'.$this->destination->cfg('mot_de_passe'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 3600,
        ];
        if ($this->sftp()) {
            $commun[CURLOPT_PROTOCOLS] = CURLPROTO_SFTP;
            $empreinte = $this->destination->cfg('empreinte');
            if ($empreinte !== '' && defined('CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256')) {
                $commun[constant('CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256')] = $empreinte;
            }
        } else {
            $commun[CURLOPT_PROTOCOLS] = CURLPROTO_FTP;
            $commun[CURLOPT_FTP_USE_EPSV] = true;
            if ($this->destination->cfg('tls', '1') === '1') {
                $commun[CURLOPT_USE_SSL] = CURLUSESSL_ALL; // FTPS explicite obligatoire
            }
        }
        curl_setopt_array($curl, $options + $commun);
        $ok = curl_exec($curl);
        $erreur = curl_error($curl);
        curl_close($curl);
        if ($ok === false) {
            throw new RuntimeException(__('sauvegardes.errors.distant', ['message' => $erreur]));
        }
    }
}
