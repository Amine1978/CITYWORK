<?php

namespace App\Services\Sauvegardes\Destinations;

use App\Models\SauvegardeDestination;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cloud relié par OAuth 2 (Google Drive, Dropbox, OneDrive) : l'administrateur enregistre
 * une application chez le fournisseur (identifiant et secret), puis clique « Connecter » ;
 * le jeton de rafraîchissement obtenu est gardé chiffré et sert à chaque envoi.
 */
abstract class OAuthDestination implements Destination
{
    /** Envoi par morceaux (multiple de 320 Kio, exigé par OneDrive). */
    protected const MORCEAU = 10 * 1024 * 1024;

    private ?string $jeton = null;

    public function __construct(protected readonly SauvegardeDestination $destination) {}

    abstract protected function urlAutorisation(): string;

    abstract protected function urlJeton(): string;

    abstract protected function portees(): string;

    /**
     * Paramètres propres au fournisseur ajoutés à l'URL d'autorisation.
     *
     * @return array<string, string>
     */
    protected function parametresAutorisation(): array
    {
        return [];
    }

    /** Lien vers la page d'autorisation du fournisseur. */
    public function lienAutorisation(string $redirection, string $etat): string
    {
        return $this->urlAutorisation().'?'.http_build_query([
            'client_id' => $this->destination->cfg('client_id'),
            'redirect_uri' => $redirection,
            'response_type' => 'code',
            'scope' => $this->portees(),
            'state' => $etat,
        ] + $this->parametresAutorisation());
    }

    /** Échange le code d'autorisation contre un jeton de rafraîchissement, enregistré. */
    public function connecter(string $code, string $redirection): void
    {
        $r = Http::asForm()->timeout(30)->post($this->urlJeton(), [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirection,
            'client_id' => $this->destination->cfg('client_id'),
            'client_secret' => $this->destination->cfg('client_secret'),
        ]);
        $rafraichissement = $r->json('refresh_token');
        if ($r->failed() || ! is_string($rafraichissement) || $rafraichissement === '') {
            throw new RuntimeException(__('sauvegardes.errors.oauth', ['message' => $this->messageErreur($r)]));
        }
        $this->enregistrer(['refresh_token' => $rafraichissement]);
    }

    /** Jeton d'accès (rafraîchi une fois par instance). */
    protected function jeton(): string
    {
        if ($this->jeton !== null) {
            return $this->jeton;
        }
        $rafraichissement = $this->destination->cfg('refresh_token');
        if ($rafraichissement === '') {
            throw new RuntimeException(__('sauvegardes.errors.non_connecte'));
        }
        $r = Http::asForm()->timeout(30)->post($this->urlJeton(), [
            'grant_type' => 'refresh_token',
            'refresh_token' => $rafraichissement,
            'client_id' => $this->destination->cfg('client_id'),
            'client_secret' => $this->destination->cfg('client_secret'),
        ]);
        $jeton = $r->json('access_token');
        if ($r->failed() || ! is_string($jeton) || $jeton === '') {
            throw new RuntimeException(__('sauvegardes.errors.oauth', ['message' => $this->messageErreur($r)]));
        }
        // Certains fournisseurs (Microsoft) renouvellent le jeton de rafraîchissement.
        $nouveau = $r->json('refresh_token');
        if (is_string($nouveau) && $nouveau !== '' && $nouveau !== $rafraichissement) {
            $this->enregistrer(['refresh_token' => $nouveau]);
        }

        return $this->jeton = $jeton;
    }

    protected function http(): PendingRequest
    {
        return Http::withToken($this->jeton())->timeout(600)->connectTimeout(20);
    }

    /**
     * @param  array<string, mixed>  $valeurs
     */
    protected function enregistrer(array $valeurs): void
    {
        $this->destination->config = $valeurs + $this->destination->config;
        $this->destination->save();
    }

    protected function verifier(Response $r): Response
    {
        if ($r->failed()) {
            throw new RuntimeException(__('sauvegardes.errors.distant', ['message' => $this->messageErreur($r)]));
        }

        return $r;
    }

    protected function messageErreur(Response $r): string
    {
        $m = $r->json('error_description') ?? $r->json('error.message') ?? $r->json('error_summary') ?? $r->json('error');

        return is_string($m) && $m !== '' ? $m : 'HTTP '.$r->status();
    }

    /**
     * Parcourt le fichier par morceaux : fn (string $donnees, int $debut, int $taille).
     */
    protected function parMorceaux(string $chemin, callable $envoyer): void
    {
        $taille = (int) filesize($chemin);
        $f = fopen($chemin, 'rb');
        if ($f === false) {
            throw new RuntimeException(__('sauvegardes.errors.lecture', ['fichier' => $chemin]));
        }
        try {
            $debut = 0;
            do {
                $donnees = (string) fread($f, static::MORCEAU);
                $envoyer($donnees, $debut, $taille);
                $debut += strlen($donnees);
            } while ($debut < $taille);
        } finally {
            fclose($f);
        }
    }
}
