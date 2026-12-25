<?php

namespace App\Services\Sauvegardes\Destinations;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * OneDrive (Microsoft 365 ou compte personnel) via Microsoft Graph : session d'envoi par
 * morceaux de 10 Mio.
 */
class OneDriveDestination extends OAuthDestination
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0/me/drive';

    protected function urlAutorisation(): string
    {
        return 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize';
    }

    protected function urlJeton(): string
    {
        return 'https://login.microsoftonline.com/common/oauth2/v2.0/token';
    }

    protected function portees(): string
    {
        return 'offline_access Files.ReadWrite';
    }

    public function envoyer(string $chemin, string $nom): string
    {
        $dossier = implode('/', array_map('rawurlencode', explode('/', $this->dossier())));
        $session = (string) $this->verifier($this->http()->post(self::GRAPH.'/root:/'.$dossier.'/'.rawurlencode($nom).':/createUploadSession', [
            'item' => ['@microsoft.graph.conflictBehavior' => 'rename'],
        ]))->json('uploadUrl');
        if ($session === '') {
            throw new RuntimeException(__('sauvegardes.errors.distant', ['message' => 'uploadUrl']));
        }

        $id = '';
        $this->parMorceaux($chemin, function (string $donnees, int $debut, int $taille) use ($session, &$id) {
            $fin = $debut + strlen($donnees) - 1;
            // L'URL de session est pré-autorisée : pas d'en-tête Authorization.
            $r = $this->verifier(Http::timeout(600)->withHeaders(['Content-Range' => "bytes {$debut}-{$fin}/{$taille}"])
                ->withBody($donnees, 'application/octet-stream')->put($session));
            if (is_string($r->json('id'))) {
                $id = $r->json('id');
            }
        });
        if ($id === '') {
            throw new RuntimeException(__('sauvegardes.errors.distant', ['message' => 'id']));
        }

        return $id;
    }

    public function supprimer(string $idDistant): void
    {
        $r = $this->http()->delete(self::GRAPH.'/items/'.rawurlencode($idDistant));
        if ($r->status() !== 404) {
            $this->verifier($r);
        }
    }

    public function tester(): void
    {
        $this->verifier($this->http()->get(self::GRAPH, ['$select' => 'id']));
    }

    private function dossier(): string
    {
        return trim($this->destination->cfg('dossier', 'CITYWORK sauvegardes') ?: 'CITYWORK sauvegardes', '/');
    }
}
