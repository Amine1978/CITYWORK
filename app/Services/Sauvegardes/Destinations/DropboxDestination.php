<?php

namespace App\Services\Sauvegardes\Destinations;

/**
 * Dropbox : session d'envoi par morceaux (pas de limite de 150 Mo), dossier de
 * l'application.
 */
class DropboxDestination extends OAuthDestination
{
    private const CONTENU = 'https://content.dropboxapi.com/2';

    private const API = 'https://api.dropboxapi.com/2';

    protected function urlAutorisation(): string
    {
        return 'https://www.dropbox.com/oauth2/authorize';
    }

    protected function urlJeton(): string
    {
        return 'https://api.dropboxapi.com/oauth2/token';
    }

    protected function portees(): string
    {
        return 'files.content.write files.content.read';
    }

    protected function parametresAutorisation(): array
    {
        return ['token_access_type' => 'offline'];
    }

    public function envoyer(string $chemin, string $nom): string
    {
        $session = (string) $this->verifier($this->http()->withHeaders(['Dropbox-API-Arg' => json_encode(['close' => false])])
            ->withBody('', 'application/octet-stream')->post(self::CONTENU.'/files/upload_session/start'))->json('session_id');

        $destination = $this->dossier().'/'.$nom;
        $resultat = '';
        $this->parMorceaux($chemin, function (string $donnees, int $debut, int $taille) use ($session, $destination, &$resultat) {
            $curseur = ['session_id' => $session, 'offset' => $debut];
            if ($debut + strlen($donnees) < $taille) {
                $this->verifier($this->http()->withHeaders(['Dropbox-API-Arg' => json_encode(['cursor' => $curseur, 'close' => false])])
                    ->withBody($donnees, 'application/octet-stream')->post(self::CONTENU.'/files/upload_session/append_v2'));

                return;
            }
            $resultat = (string) $this->verifier($this->http()->withHeaders(['Dropbox-API-Arg' => json_encode([
                'cursor' => $curseur,
                'commit' => ['path' => $destination, 'mode' => 'add', 'autorename' => true],
            ])])->withBody($donnees, 'application/octet-stream')->post(self::CONTENU.'/files/upload_session/finish'))->json('path_lower');
        });

        return $resultat !== '' ? $resultat : $destination;
    }

    public function supprimer(string $idDistant): void
    {
        $r = $this->http()->post(self::API.'/files/delete_v2', ['path' => $idDistant]);
        if ($r->status() !== 409) { // déjà supprimé
            $this->verifier($r);
        }
    }

    public function tester(): void
    {
        $this->verifier($this->http()->withBody('null', 'application/json')->post(self::API.'/users/get_current_account'));
    }

    private function dossier(): string
    {
        return '/'.trim($this->destination->cfg('dossier', 'CITYWORK sauvegardes') ?: 'CITYWORK sauvegardes', '/');
    }
}
