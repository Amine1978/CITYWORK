<?php

namespace App\Services\Sauvegardes\Destinations;

use App\Models\SauvegardeDestination;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Stockage compatible S3 (Amazon S3, OVHcloud Object Storage, Scaleway, Backblaze B2,
 * Wasabi, MinIO…) : requêtes signées AWS Signature V4, fichier envoyé en flux.
 */
class S3Destination implements Destination
{
    public function __construct(private readonly SauvegardeDestination $destination) {}

    public function envoyer(string $chemin, string $nom): string
    {
        $cle = $this->prefixe().$nom;
        $flux = fopen($chemin, 'rb');
        if ($flux === false) {
            throw new RuntimeException(__('sauvegardes.errors.lecture', ['fichier' => $chemin]));
        }
        try {
            $this->verifier($this->requete('PUT', $cle, [], Utils::streamFor($flux), [
                'Content-Type' => 'application/zip',
                'Content-Length' => (string) filesize($chemin),
            ]));
        } finally {
            if (is_resource($flux)) {
                fclose($flux);
            }
        }

        return $cle;
    }

    public function supprimer(string $idDistant): void
    {
        $this->verifier($this->requete('DELETE', $idDistant));
    }

    public function tester(): void
    {
        $this->verifier($this->requete('GET', '', ['list-type' => '2', 'max-keys' => '1', 'prefix' => $this->prefixe()]));
    }

    private function prefixe(): string
    {
        $p = trim($this->destination->cfg('prefixe'), '/');

        return $p === '' ? '' : $p.'/';
    }

    /**
     * @param  array<string, string>  $query
     * @param  array<string, string>  $entetes
     */
    private function requete(string $methode, string $cle, array $query = [], mixed $corps = null, array $entetes = []): Response
    {
        $d = $this->destination;
        foreach (['endpoint', 'bucket', 'cle_acces', 'secret'] as $champ) {
            if ($d->cfg($champ) === '') {
                throw new RuntimeException(__('sauvegardes.errors.config', ['champ' => __('sauvegardes.champs.'.$champ)]));
            }
        }
        $endpoint = rtrim($d->cfg('endpoint'), '/');
        if (! str_starts_with($endpoint, 'https://') && ! str_starts_with($endpoint, 'http://')) {
            $endpoint = 'https://'.$endpoint;
        }
        $hote = (string) parse_url($endpoint, PHP_URL_HOST);
        $port = parse_url($endpoint, PHP_URL_PORT);
        $schema = (string) parse_url($endpoint, PHP_URL_SCHEME);
        $bucket = $d->cfg('bucket');
        $cheminStyle = $d->cfg('chemin_style', '1') === '1';

        $hoteRequete = ($cheminStyle ? $hote : $bucket.'.'.$hote).($port ? ':'.$port : '');
        $segments = array_merge($cheminStyle ? [$bucket] : [], $cle === '' ? [] : explode('/', $cle));
        $uri = '/'.implode('/', array_map('rawurlencode', $segments));
        if ($cle === '' && $uri !== '/') {
            $uri .= '/';
        }

        ksort($query);
        $requeteCanon = implode('&', array_map(fn ($k, $v) => rawurlencode($k).'='.rawurlencode($v), array_keys($query), $query));

        $maintenant = gmdate('Ymd\THis\Z');
        $jour = substr($maintenant, 0, 8);
        $region = $d->cfg('region', 'us-east-1') ?: 'us-east-1';
        $hash = 'UNSIGNED-PAYLOAD';
        $signes = ['host' => $hoteRequete, 'x-amz-content-sha256' => $hash, 'x-amz-date' => $maintenant];
        ksort($signes);
        $entetesCanon = implode('', array_map(fn ($k, $v) => $k.':'.trim($v)."\n", array_keys($signes), $signes));
        $listeSignes = implode(';', array_keys($signes));
        $canon = implode("\n", [$methode, $uri, $requeteCanon, $entetesCanon, $listeSignes, $hash]);
        $portee = $jour.'/'.$region.'/s3/aws4_request';
        $aSigner = implode("\n", ['AWS4-HMAC-SHA256', $maintenant, $portee, hash('sha256', $canon)]);

        $k = hash_hmac('sha256', $jour, 'AWS4'.$d->cfg('secret'), true);
        $k = hash_hmac('sha256', $region, $k, true);
        $k = hash_hmac('sha256', 's3', $k, true);
        $k = hash_hmac('sha256', 'aws4_request', $k, true);
        $signature = hash_hmac('sha256', $aSigner, $k);

        $url = $schema.'://'.$hoteRequete.$uri.($requeteCanon !== '' ? '?'.$requeteCanon : '');
        $client = Http::timeout(3600)->connectTimeout(20)->withHeaders($entetes + [
            'x-amz-date' => $maintenant,
            'x-amz-content-sha256' => $hash,
            'Authorization' => 'AWS4-HMAC-SHA256 Credential='.$d->cfg('cle_acces').'/'.$portee.', SignedHeaders='.$listeSignes.', Signature='.$signature,
        ]);
        if ($corps !== null) {
            $client = $client->withBody($corps, $entetes['Content-Type'] ?? 'application/octet-stream');
        }

        return $client->send($methode, $url);
    }

    private function verifier(Response $reponse): void
    {
        if ($reponse->failed()) {
            $message = preg_match('/<Message>(.*?)<\/Message>/s', $reponse->body(), $m) === 1 ? $m[1] : 'HTTP '.$reponse->status();
            throw new RuntimeException(__('sauvegardes.errors.distant', ['message' => $message]));
        }
    }
}
