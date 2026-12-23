<?php

namespace App\Services\ElFatoora\Signature;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * Signature fournisseur El Fatoora (XAdES-B enveloppée, Id « SigFrs ») selon les spécifications
 * techniques TTN v3.0 et la politique de signature OID 2.16.788.1.2.1.3 : C14N exclusive,
 * RSA-SHA256, référence au document filtrée (hors ds:Signature et RefTtnVal) et référence aux
 * propriétés signées. Le XML est signé tel quel, sans réindentation.
 */
class XadesSignataire
{
    public const DS = 'http://www.w3.org/2000/09/xmldsig#';

    public const XADES = 'http://uri.etsi.org/01903/v1.3.2#';

    private const C14N_EXC = 'http://www.w3.org/2001/10/xml-exc-c14n#';

    private const XPATH = 'http://www.w3.org/TR/1999/REC-xpath-19991116';

    private const SHA256 = 'http://www.w3.org/2001/04/xmlenc#sha256';

    private DOMDocument $doc;

    public function signer(string $xml, Certificat $certificat): string
    {
        $this->doc = new DOMDocument;
        if (! $this->doc->loadXML($xml) || ! $this->doc->documentElement) {
            throw new RuntimeException('XML illisible');
        }
        $racine = $this->doc->documentElement;
        $empreinteDocument = self::empreinteDocument($this->doc);

        $sig = $this->ds($racine, 'Signature', null, ['Id' => 'SigFrs']);
        $si = $this->ds($sig, 'SignedInfo');
        $this->ds($si, 'CanonicalizationMethod', null, ['Algorithm' => self::C14N_EXC]);
        $this->ds($si, 'SignatureMethod', null, ['Algorithm' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256']);

        $refDoc = $this->ds($si, 'Reference', null, ['Id' => 'r-id-frs', 'Type' => '', 'URI' => '']);
        $tr = $this->ds($refDoc, 'Transforms');
        $this->ds($this->ds($tr, 'Transform', null, ['Algorithm' => self::XPATH]), 'XPath', 'not(ancestor-or-self::ds:Signature)');
        $this->ds($this->ds($tr, 'Transform', null, ['Algorithm' => self::XPATH]), 'XPath', 'not(ancestor-or-self::RefTtnVal)');
        $this->ds($tr, 'Transform', null, ['Algorithm' => self::C14N_EXC]);
        $this->ds($refDoc, 'DigestMethod', null, ['Algorithm' => self::SHA256]);
        $this->ds($refDoc, 'DigestValue', $empreinteDocument);

        $refProps = $this->ds($si, 'Reference', null, ['Type' => 'http://uri.etsi.org/01903#SignedProperties', 'URI' => '#xades-SigFrs']);
        $this->ds($this->ds($refProps, 'Transforms'), 'Transform', null, ['Algorithm' => self::C14N_EXC]);
        $this->ds($refProps, 'DigestMethod', null, ['Algorithm' => self::SHA256]);
        $digestProps = $this->ds($refProps, 'DigestValue', '');

        $valeur = $this->ds($sig, 'SignatureValue', '', ['Id' => 'value-SigFrs']);
        $x509 = $this->ds($this->ds($sig, 'KeyInfo'), 'X509Data');
        foreach ([$certificat->der, ...$certificat->chaine] as $der) {
            $this->ds($x509, 'X509Certificate', base64_encode($der));
        }

        $props = $this->proprietes($this->ds($sig, 'Object'), $certificat);
        $digestProps->nodeValue = base64_encode(hash('sha256', (string) $props->C14N(true, false), true));

        if (! openssl_sign((string) $si->C14N(true, false), $brut, $certificat->cle, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signature RSA impossible');
        }
        $valeur->nodeValue = base64_encode($brut);

        return (string) $this->doc->saveXML();
    }

    /**
     * Contrôle d'une signature SigFrs (fichier signé hors application puis importé) :
     * empreintes du document et des propriétés, valeur de signature.
     *
     * @return list<string> anomalies (vide si la signature est valide)
     */
    public function verifier(string $xml): array
    {
        // Tel quel, puis sans les espaces entre balises (fichier réindenté après signature).
        $anomalies = $this->verifierDocument($xml, true);

        return $anomalies === [] ? [] : ($this->verifierDocument($xml, false) === [] ? [] : $anomalies);
    }

    /**
     * @return list<string>
     */
    private function verifierDocument(string $xml, bool $espaces): array
    {
        $doc = new DOMDocument;
        $doc->preserveWhiteSpace = $espaces;
        if (trim($xml) === '' || ! @$doc->loadXML($xml)) {
            return ['XML illisible'];
        }
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('ds', self::DS);
        $sig = $xp->query('//ds:Signature[@Id="SigFrs"]')->item(0);
        if (! $sig instanceof DOMElement) {
            return ['signature SigFrs absente'];
        }
        $anomalies = [];
        $attendu = trim((string) $xp->query('ds:SignedInfo/ds:Reference[@URI=""]/ds:DigestValue', $sig)->item(0)?->textContent);
        if ($attendu !== self::empreinteDocument($doc)) {
            $anomalies[] = 'empreinte du document';
        }
        $props = $xp->query('.//*[local-name()="SignedProperties"]', $sig)->item(0);
        $attenduProps = trim((string) $xp->query('ds:SignedInfo/ds:Reference[@URI="#'.($props instanceof DOMElement ? $props->getAttribute('Id') : '').'"]/ds:DigestValue', $sig)->item(0)?->textContent);
        if (! $props || $attenduProps !== base64_encode(hash('sha256', (string) $props->C14N(true, false), true))) {
            $anomalies[] = 'empreinte des propriétés signées';
        }
        $si = $xp->query('ds:SignedInfo', $sig)->item(0);
        $cert = trim((string) $xp->query('ds:KeyInfo/ds:X509Data/ds:X509Certificate', $sig)->item(0)?->textContent);
        $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split($cert, 64, "\n")."-----END CERTIFICATE-----\n";
        $valeur = base64_decode(trim((string) $xp->query('ds:SignatureValue', $sig)->item(0)?->textContent));
        if (! $si || $cert === '' || openssl_verify((string) $si->C14N(true, false), $valeur, $pem, OPENSSL_ALGO_SHA256) !== 1) {
            $anomalies[] = 'valeur de signature';
        }

        return $anomalies;
    }

    /**
     * Empreinte SHA-256 du document hors signatures et hors RefTtnVal (transformations XPath
     * de la référence « r-id-frs »), en C14N exclusive.
     */
    public static function empreinteDocument(DOMDocument $source): string
    {
        $doc = new DOMDocument;
        $doc->loadXML((string) $source->saveXML());
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('ds', self::DS);
        foreach (iterator_to_array($xp->query('//ds:Signature | //RefTtnVal')) as $n) {
            $n->parentNode?->removeChild($n);
        }

        return base64_encode(hash('sha256', (string) $doc->C14N(true, false), true));
    }

    private function proprietes(DOMElement $objet, Certificat $certificat): DOMElement
    {
        $qp = $this->xa($objet, 'QualifyingProperties', null, ['Target' => '#SigFrs']);
        $sp = $this->xa($qp, 'SignedProperties', null, ['Id' => 'xades-SigFrs']);
        $ssp = $this->xa($sp, 'SignedSignatureProperties');
        $this->xa($ssp, 'SigningTime', gmdate('Y-m-d\TH:i:s\Z'));

        $cert = $this->xa($this->xa($ssp, 'SigningCertificateV2'), 'Cert');
        $digest = $this->xa($cert, 'CertDigest');
        $this->ds($digest, 'DigestMethod', null, ['Algorithm' => 'http://www.w3.org/2000/09/xmldsig#sha1']);
        $this->ds($digest, 'DigestValue', base64_encode(sha1($certificat->der, true)));
        $this->xa($cert, 'IssuerSerialV2', base64_encode(Der::issuerSerialV2($certificat->der)));

        /** @var array{oid: string, description: string, empreinte: string, uri: string} $politique */
        $politique = config('citywork.elfatoora.politique');
        $spi = $this->xa($this->xa($ssp, 'SignaturePolicyIdentifier'), 'SignaturePolicyId');
        $id = $this->xa($spi, 'SigPolicyId');
        $this->xa($id, 'Identifier', $politique['oid'], ['Qualifier' => 'OIDAsURN']);
        $this->xa($id, 'Description', $politique['description']);
        $hash = $this->xa($spi, 'SigPolicyHash');
        $this->ds($hash, 'DigestMethod', null, ['Algorithm' => self::SHA256]);
        $this->ds($hash, 'DigestValue', $politique['empreinte']);
        $this->xa($this->xa($this->xa($spi, 'SigPolicyQualifiers'), 'SigPolicyQualifier'), 'SPURI', $politique['uri']);

        $roles = $this->xa($this->xa($ssp, 'SignerRoleV2'), 'ClaimedRoles');
        $this->xa($roles, 'ClaimedRole', (string) config('citywork.elfatoora.role_signataire'));

        $format = $this->xa($this->xa($sp, 'SignedDataObjectProperties'), 'DataObjectFormat', null, ['ObjectReference' => '#r-id-frs']);
        $this->xa($format, 'MimeType', 'application/octet-stream');

        return $sp;
    }

    /**
     * @param  array<string, string>  $attributs
     */
    private function ds(DOMElement $parent, string $nom, ?string $texte = null, array $attributs = []): DOMElement
    {
        return $this->element($parent, self::DS, 'ds:'.$nom, $texte, $attributs);
    }

    /**
     * @param  array<string, string>  $attributs
     */
    private function xa(DOMElement $parent, string $nom, ?string $texte = null, array $attributs = []): DOMElement
    {
        return $this->element($parent, self::XADES, 'xades:'.$nom, $texte, $attributs);
    }

    /**
     * @param  array<string, string>  $attributs
     */
    private function element(DOMElement $parent, string $ns, string $nom, ?string $texte, array $attributs): DOMElement
    {
        $el = $this->doc->createElementNS($ns, $nom);
        if ($texte !== null) {
            $el->appendChild($this->doc->createTextNode($texte));
        }
        foreach ($attributs as $k => $v) {
            $el->setAttribute($k, $v);
        }
        $parent->appendChild($el);

        return $el;
    }
}
