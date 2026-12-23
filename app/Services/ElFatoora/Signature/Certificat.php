<?php

namespace App\Services\ElFatoora\Signature;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Certificat de signature El Fatoora : fichier .p12/.pfx délivré par l'ANCE, ou certificat de
 * simulation auto-signé (mode simulation uniquement, refusé par TTN).
 */
final class Certificat
{
    /**
     * @param  list<string>  $chaine  certificats de la chaîne (DER), hors certificat du signataire
     */
    private function __construct(
        public readonly OpenSSLAsymmetricKey $cle,
        public readonly string $der,
        public readonly array $chaine,
        public readonly bool $simulation,
    ) {}

    public static function depuisP12(string $contenu, string $motDePasse): self
    {
        if (! openssl_pkcs12_read($contenu, $p12, $motDePasse)) {
            throw new RuntimeException(self::erreurOpenssl('PKCS#12 illisible ou mot de passe incorrect'));
        }
        $cle = openssl_pkey_get_private($p12['pkey']);
        if ($cle === false) {
            throw new RuntimeException(self::erreurOpenssl('clé privée illisible'));
        }

        return new self($cle, self::pemVersDer($p12['cert']), array_map(self::pemVersDer(...), array_values($p12['extracerts'] ?? [])), false);
    }

    /**
     * Certificat de simulation, créé une fois et conservé dans le stockage privé.
     */
    public static function simulation(): self
    {
        $disque = Storage::disk('local');
        $chemin = 'elfatoora/simulation.p12';
        if (! $disque->exists($chemin)) {
            $cfg = ['config' => resource_path('elfatoora/openssl.cnf'), 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
            $cle = openssl_pkey_new($cfg);
            $csr = $cle ? openssl_csr_new(['commonName' => 'CITYWORK SIMULATION EL FATOORA', 'organizationName' => 'CITYWORK', 'countryName' => 'TN'], $cle, $cfg) : false;
            $cert = $cle && $csr instanceof \OpenSSLCertificateSigningRequest ? openssl_csr_sign($csr, null, $cle, 3650, $cfg, random_int(1, PHP_INT_MAX)) : false;
            if (! $cle || ! $cert || ! openssl_pkcs12_export($cert, $p12, $cle, 'simulation')) {
                throw new RuntimeException(self::erreurOpenssl('génération du certificat de simulation impossible'));
            }
            $disque->put($chemin, $p12);
        }
        $c = self::depuisP12((string) $disque->get($chemin), 'simulation');

        return new self($c->cle, $c->der, [], true);
    }

    public function base64(): string
    {
        return base64_encode($this->der);
    }

    /**
     * @return array{sujet: string, emetteur: string, debut: CarbonImmutable, fin: CarbonImmutable, serie: string}
     */
    public function infos(): array
    {
        $x = openssl_x509_parse($this->pem());
        if ($x === false) {
            throw new RuntimeException(self::erreurOpenssl('certificat illisible'));
        }
        $nom = fn (array $n) => (string) ($n['CN'] ?? $n['O'] ?? '');

        return [
            'sujet' => $nom($x['subject']),
            'emetteur' => $nom($x['issuer']),
            'debut' => CarbonImmutable::createFromTimestamp($x['validFrom_time_t']),
            'fin' => CarbonImmutable::createFromTimestamp($x['validTo_time_t']),
            'serie' => (string) $x['serialNumberHex'],
        ];
    }

    public function pem(): string
    {
        return "-----BEGIN CERTIFICATE-----\n".chunk_split($this->base64(), 64, "\n")."-----END CERTIFICATE-----\n";
    }

    private static function pemVersDer(string $pem): string
    {
        return (string) base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $pem));
    }

    private static function erreurOpenssl(string $contexte): string
    {
        $erreurs = [];
        while ($e = openssl_error_string()) {
            $erreurs[] = $e;
        }

        return $contexte.($erreurs ? ' ('.implode(' ; ', array_slice($erreurs, 0, 2)).')' : '');
    }
}
