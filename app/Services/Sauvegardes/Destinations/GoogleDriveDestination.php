<?php

namespace App\Services\Sauvegardes\Destinations;

use RuntimeException;

/**
 * Google Drive : dossier créé par l'application (portée drive.file : elle ne voit que ses
 * propres fichiers), envoi « resumable » par morceaux.
 */
class GoogleDriveDestination extends OAuthDestination
{
    private const API = 'https://www.googleapis.com/drive/v3/files';

    private const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files';

    protected function urlAutorisation(): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth';
    }

    protected function urlJeton(): string
    {
        return 'https://oauth2.googleapis.com/token';
    }

    protected function portees(): string
    {
        return 'https://www.googleapis.com/auth/drive.file';
    }

    protected function parametresAutorisation(): array
    {
        return ['access_type' => 'offline', 'prompt' => 'consent'];
    }

    public function envoyer(string $chemin, string $nom): string
    {
        $session = $this->verifier($this->http()->withHeaders([
            'X-Upload-Content-Type' => 'application/zip',
            'X-Upload-Content-Length' => (string) filesize($chemin),
        ])->post(self::UPLOAD.'?uploadType=resumable&fields=id', [
            'name' => $nom,
            'parents' => [$this->dossier()],
            'mimeType' => 'application/zip',
        ]))->header('Location');
        if ($session === '') {
            throw new RuntimeException(__('sauvegardes.errors.distant', ['message' => 'Location']));
        }

        $id = '';
        $this->parMorceaux($chemin, function (string $donnees, int $debut, int $taille) use ($session, &$id) {
            $fin = $debut + strlen($donnees) - 1;
            $r = $this->http()->withHeaders(['Content-Range' => $taille === 0 ? 'bytes */0' : "bytes {$debut}-{$fin}/{$taille}"])
                ->withBody($donnees, 'application/zip')->put($session);
            if ($r->status() === 308) {
                return; // morceau reçu, la suite est attendue
            }
            $id = (string) $this->verifier($r)->json('id');
        });
        if ($id === '') {
            throw new RuntimeException(__('sauvegardes.errors.distant', ['message' => 'id']));
        }

        return $id;
    }

    public function supprimer(string $idDistant): void
    {
        $r = $this->http()->delete(self::API.'/'.rawurlencode($idDistant));
        if ($r->status() !== 404) {
            $this->verifier($r);
        }
    }

    public function tester(): void
    {
        $this->dossier();
    }

    /** Identifiant du dossier de sauvegarde, créé au premier envoi. */
    private function dossier(): string
    {
        $id = $this->destination->cfg('dossier_id');
        if ($id !== '' && $this->http()->get(self::API.'/'.rawurlencode($id), ['fields' => 'id,trashed'])->json('trashed') === false) {
            return $id;
        }
        $id = (string) $this->verifier($this->http()->post(self::API.'?fields=id', [
            'name' => $this->destination->cfg('dossier', 'CITYWORK sauvegardes') ?: 'CITYWORK sauvegardes',
            'mimeType' => 'application/vnd.google-apps.folder',
        ]))->json('id');
        $this->enregistrer(['dossier_id' => $id]);

        return $id;
    }
}
