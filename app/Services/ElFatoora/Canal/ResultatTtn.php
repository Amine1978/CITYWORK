<?php

namespace App\Services\ElFatoora\Canal;

use Carbon\CarbonImmutable;

/**
 * Résultat du traitement d'une pièce par TTN : validée (référence unique, QR code, XML signé
 * par TTN) ou rejetée (erreurs).
 */
final class ResultatTtn
{
    /**
     * @param  list<string>  $erreurs
     */
    public function __construct(
        public readonly bool $valide,
        public readonly ?string $reference = null,
        public readonly ?CarbonImmutable $date = null,
        public readonly ?string $qr = null,
        public readonly ?string $xml = null,
        public readonly array $erreurs = [],
    ) {}

    /**
     * Lecture du XML validé renvoyé par TTN : RefTtnVal (ReferenceTTN I-88, ReferenceDate I-37,
     * ReferenceCEV en PNG base64), dans l'ordre du schéma ou dans celui des réponses réelles.
     */
    public static function depuisXmlValide(string $xml): self
    {
        $doc = new \DOMDocument;
        if (trim($xml) === '' || ! @$doc->loadXML($xml)) {
            return new self(false, erreurs: ['Réponse TTN illisible']);
        }
        $xp = new \DOMXPath($doc);
        $ref = trim((string) $xp->query('//RefTtnVal/ReferenceTTN | //RefTtnVal/Reference')->item(0)?->textContent);
        if ($ref === '') {
            return new self(false, erreurs: ['Référence TTN absente de la réponse']);
        }
        $date = trim((string) $xp->query('//RefTtnVal/ReferenceDate/DateText')->item(0)?->textContent);
        $qr = trim((string) $xp->query('//RefTtnVal/ReferenceCEV | //RefTtnVal/ReferenceCev')->item(0)?->textContent);

        return new self(
            true,
            $ref,
            $date !== '' ? (CarbonImmutable::createFromFormat('dmyHi', $date, 'Africa/Tunis') ?: null) : null,
            $qr !== '' ? preg_replace('/\s+/', '', $qr) : null,
            $xml,
        );
    }
}
