<?php

namespace App\Services\ElFatoora\Signature;

use RuntimeException;

/**
 * Lecture et encodage DER minimaux pour XAdES : émetteur et numéro de série du certificat,
 * IssuerSerialV2 ::= SEQUENCE { issuer GeneralNames, serialNumber INTEGER }.
 */
final class Der
{
    /**
     * Nom de l'émetteur (Name, DER) et numéro de série (INTEGER, DER) d'un certificat X.509.
     *
     * @return array{issuer: string, serial: string}
     */
    public static function emetteurEtSerie(string $certificatDer): array
    {
        $cert = self::tlv($certificatDer, 0);           // Certificate SEQUENCE
        $tbs = self::tlv($certificatDer, $cert['debut']); // TBSCertificate SEQUENCE
        $pos = $tbs['debut'];
        $el = self::tlv($certificatDer, $pos);
        if ($el['tag'] === 0xA0) {                       // [0] version (facultative)
            $pos = $el['fin'];
            $el = self::tlv($certificatDer, $pos);
        }
        $serial = substr($certificatDer, $pos, $el['fin'] - $pos);
        $pos = $el['fin'];
        $pos = self::tlv($certificatDer, $pos)['fin'];   // signature AlgorithmIdentifier
        $issuer = self::tlv($certificatDer, $pos);

        return ['issuer' => substr($certificatDer, $pos, $issuer['fin'] - $pos), 'serial' => $serial];
    }

    public static function issuerSerialV2(string $certificatDer): string
    {
        ['issuer' => $issuer, 'serial' => $serial] = self::emetteurEtSerie($certificatDer);
        $generalNames = self::encoder(0x30, self::encoder(0xA4, $issuer)); // directoryName [4] EXPLICIT

        return self::encoder(0x30, $generalNames.$serial);
    }

    public static function encoder(int $tag, string $contenu): string
    {
        $n = strlen($contenu);
        if ($n < 0x80) {
            $longueur = chr($n);
        } else {
            $octets = ltrim(pack('N', $n), "\0");
            $longueur = chr(0x80 | strlen($octets)).$octets;
        }

        return chr($tag).$longueur.$contenu;
    }

    /**
     * @return array{tag: int, debut: int, fin: int}
     */
    private static function tlv(string $der, int $pos): array
    {
        if ($pos + 2 > strlen($der)) {
            throw new RuntimeException('DER tronqué');
        }
        $tag = ord($der[$pos]);
        $l = ord($der[$pos + 1]);
        $debut = $pos + 2;
        if ($l & 0x80) {
            $nb = $l & 0x7F;
            $l = 0;
            for ($i = 0; $i < $nb; $i++) {
                $l = ($l << 8) | ord($der[$debut + $i]);
            }
            $debut += $nb;
        }

        return ['tag' => $tag, 'debut' => $debut, 'fin' => $debut + $l];
    }
}
