<?php

namespace App\Services\ElFatoora;

use App\Models\Avoir;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Facture;
use App\Models\FactureLigne;
use App\Support\Money;
use Carbon\CarbonInterface;
use DOMDocument;
use DOMElement;

/**
 * XML TEIF (El Fatoora, TTN) d'une facture ou d'un avoir, sans indentation (la signature porte
 * sur les octets exacts). Codes du guide d'implémentation TEIF v2.0 et du schéma 1.8.9 :
 * I-11 facture, I-12 avoir ; I-62 fournisseur, I-64 client ; I-31 date, I-32 échéance,
 * I-36 période ; I-171 HT ligne, I-183 PU HT, I-176 total HT, I-182 base taxe, I-181 total taxe,
 * I-180 TTC ; I-1601 droit de timbre, I-1602 TVA ; I-177 base, I-178 montant de taxe.
 */
class TeifBuilder
{
    private DOMDocument $doc;

    public function facture(Facture $facture): string
    {
        $facture->loadMissing(['lignes', 'client']);

        return $this->construire([
            'numero' => $facture->numero,
            'code' => 'I-11',
            'libelle' => 'Facture',
            'date' => $facture->date,
            'echeance' => $facture->echeance,
            'periode' => $facture->periode_du && $facture->periode_au ? [$facture->periode_du, $facture->periode_au] : null,
            'references' => [],
            'centre' => $facture->centre_snapshot,
            'client' => $facture->client_snapshot,
            'fiche' => $facture->client,
            'lignes' => $facture->lignes->all(),
            'taux' => $facture->taux_tva,
            'ht' => $facture->total_ht, 'tva' => $facture->tva, 'timbre' => $facture->timbre, 'net' => $facture->net,
        ]);
    }

    public function avoir(Avoir $avoir): string
    {
        $facture = $avoir->facture()->with(['lignes', 'client', 'electronique'])->firstOrFail();
        $references = [['I-89', $facture->numero, $facture->date]];
        if ($ref = $facture->electronique?->reference_ttn) {
            $references[] = ['I-88', $ref, null];
        }

        return $this->construire([
            'numero' => $avoir->numero,
            'code' => 'I-12',
            'libelle' => 'Facture d\'avoir',
            'date' => $avoir->date,
            'echeance' => null,
            'periode' => $facture->periode_du && $facture->periode_au ? [$facture->periode_du, $facture->periode_au] : null,
            'references' => $references,
            'centre' => $facture->centre_snapshot,
            'client' => $facture->client_snapshot,
            'fiche' => $facture->client,
            // Avoir partiel (résiliation) : une ligne pour le montant crédité.
            'lignes' => $avoir->partiel
                ? [new FactureLigne(['position' => 1, 'designation' => (string) $avoir->designation, 'quantite' => 1, 'unite' => null, 'prix_unitaire' => $avoir->total_ht, 'montant' => $avoir->total_ht])]
                : $facture->lignes->all(),
            'taux' => $avoir->taux_tva,
            'ht' => $avoir->total_ht, 'tva' => $avoir->tva, 'timbre' => $avoir->timbre, 'net' => $avoir->net,
        ]);
    }

    /**
     * Identifiants retenus pour la pièce, ou la liste des problèmes à corriger.
     *
     * @param  array<string, string|null>  $centre
     * @param  array<string, string|null>  $client
     * @return array{0: Identifiant, 1: Identifiant}
     */
    public static function identifiants(array $centre, array $client, ?Client $fiche): array
    {
        $problemes = [];
        // Coordonnées figées sur la pièce ; à défaut, la fiche corrigée depuis (« À compléter »).
        $mf = Identifiant::matricule($centre['matricule_fiscal'] ?? null) ?? Identifiant::matricule(Centre::current()->matricule_fiscal);
        if (! $mf) {
            $problemes[] = __('elfatoora.problemes.centre_mf', ['valeur' => Centre::current()->matricule_fiscal ?: '—']);
        }
        $id = Identifiant::client($client['identifiant_fiscal'] ?? null) ?? Identifiant::client($fiche?->identifiant_fiscal);
        if (! $id) {
            $problemes[] = __('elfatoora.problemes.client_id', ['client' => $client['raison_sociale'] ?? $fiche->raison_sociale ?? '—']);
        }
        if (! $mf || ! $id) {
            throw new TeifIncomplet($problemes);
        }

        return [$mf, $id];
    }

    /**
     * @param  array{numero: string, code: string, libelle: string, date: CarbonInterface, echeance: CarbonInterface|null,
     *     periode: array{0: CarbonInterface, 1: CarbonInterface}|null, references: list<array{0: string, 1: string, 2: CarbonInterface|null}>,
     *     centre: array<string, string|null>, client: array<string, string|null>, fiche: Client|null, lignes: list<FactureLigne>,
     *     taux: int, ht: Money, tva: Money, timbre: Money, net: Money}  $p
     */
    private function construire(array $p): string
    {
        [$mf, $idClient] = self::identifiants($p['centre'], $p['client'], $p['fiche']);
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,29}$/', $p['numero'])) {
            throw new TeifIncomplet([__('elfatoora.problemes.numero', ['numero' => $p['numero']])]);
        }

        $this->doc = new DOMDocument('1.0', 'UTF-8');
        $teif = $this->el($this->doc, 'TEIF');
        $teif->setAttribute('version', (string) config('citywork.elfatoora.version'));
        $teif->setAttribute('controlingAgency', 'TTN');

        $header = $this->el($teif, 'InvoiceHeader');
        $this->el($header, 'MessageSenderIdentifier', $mf->valeur, ['type' => $mf->type]);
        $this->el($header, 'MessageRecieverIdentifier', $idClient->valeur, ['type' => $idClient->type]);

        $body = $this->el($teif, 'InvoiceBody');
        $bgm = $this->el($body, 'Bgm');
        $this->el($bgm, 'DocumentIdentifier', $p['numero']);
        $this->el($bgm, 'DocumentType', $p['libelle'], ['code' => $p['code']]);
        if ($p['references'] !== []) {
            $refs = $this->el($bgm, 'DocumentReferences');
            foreach ($p['references'] as [$code, $valeur, $date]) {
                $this->reference($this->el($refs, 'DocumentReference'), $code, $valeur, $date);
            }
        }

        $dtm = $this->el($body, 'Dtm');
        $this->date($dtm, 'I-31', $p['date']);
        if ($p['echeance']) {
            $this->date($dtm, 'I-32', $p['echeance']);
        }
        if ($p['periode']) {
            $this->el($dtm, 'DateText', $p['periode'][0]->format('dmy').'-'.$p['periode'][1]->format('dmy'), ['format' => 'ddMMyy-ddMMyy', 'functionCode' => 'I-36']);
        }

        $this->partenaires($this->el($body, 'PartnerSection'), $p, $mf, $idClient);
        $this->paiement($body, $p);

        $lin = $this->el($body, 'LinSection');
        foreach ($p['lignes'] as $l) {
            $this->ligne($lin, $l, $p['taux']);
        }

        $moa = $this->el($body, 'InvoiceMoa');
        $this->montant($this->el($moa, 'AmountDetails'), 'I-176', $p['ht']);
        $this->montant($this->el($moa, 'AmountDetails'), 'I-182', $p['ht']);
        $this->montant($this->el($moa, 'AmountDetails'), 'I-181', $p['tva']);
        $this->montant($this->el($moa, 'AmountDetails'), 'I-180', $p['net'], MontantEnLettres::tnd($p['net']));

        $taxes = $this->el($body, 'InvoiceTax');
        if (! $p['timbre']->isZero()) {
            $t = $this->el($taxes, 'InvoiceTaxDetails');
            $this->taxe($t, 'I-1601', 'Droit de timbre', '0');
            $this->montant($this->el($t, 'AmountDetails'), 'I-178', $p['timbre']);
        }
        $t = $this->el($taxes, 'InvoiceTaxDetails');
        $this->taxe($t, 'I-1602', 'TVA', self::taux($p['taux']));
        $this->montant($this->el($t, 'AmountDetails'), 'I-177', $p['ht']);
        $this->montant($this->el($t, 'AmountDetails'), 'I-178', $p['tva']);

        return (string) $this->doc->saveXML();
    }

    /**
     * @param  array<string, mixed>  $p
     */
    private function partenaires(DOMElement $section, array $p, Identifiant $mf, Identifiant $idClient): void
    {
        /** @var array<string, string|null> $centre */
        $centre = $p['centre'];
        /** @var array<string, string|null> $client */
        $client = $p['client'];

        $frs = $this->el($section, 'PartnerDetails', null, ['functionCode' => 'I-62']);
        $this->nad($frs, $mf, (string) ($centre['nom'] ?? 'CITYWORK'), false, $centre['adresse'] ?? null);
        $this->contacts($frs, (string) ($centre['nom'] ?? 'CITYWORK'), $centre['telephone'] ?? null, $centre['email'] ?? null);

        $cli = $this->el($section, 'PartnerDetails', null, ['functionCode' => 'I-64']);
        $nom = (string) ($client['raison_sociale'] ?? '');
        $this->nad($cli, $idClient, $nom, $idClient->estPersonnePhysique(), $client['adresse'] ?? null);
        if (filled($client['compte_comptable'] ?? null)) {
            $this->reference($this->el($cli, 'RffSection'), 'I-81', (string) $client['compte_comptable'], null);
        }
        $this->contacts($cli, $nom, $client['telephone'] ?? null, $client['email'] ?? null);
    }

    private function nad(DOMElement $parent, Identifiant $id, string $nom, bool $physique, ?string $adresse): void
    {
        $nad = $this->el($parent, 'Nad');
        $this->el($nad, 'PartnerIdentifier', $id->valeur, ['type' => $id->type]);
        $this->el($nad, 'PartnerName', $this->texte($nom, 200), ['nameType' => $physique ? 'Physical' : 'Qualification']);
        $adr = $this->el($nad, 'PartnerAdresses', null, ['lang' => 'fr']);
        $this->el($adr, 'AdressDescription', $this->texte((string) $adresse, 500));
        $this->el($adr, 'Country', 'TN', ['codeList' => 'ISO_3166-1']);
    }

    private function contacts(DOMElement $parent, string $nom, ?string $telephone, ?string $email): void
    {
        foreach ([['I-101', $telephone], ['I-103', $email]] as [$moyen, $valeur]) {
            if (blank($valeur)) {
                continue;
            }
            $cta = $this->el($parent, 'CtaSection');
            $contact = $this->el($cta, 'Contact', null, ['functionCode' => 'I-94']);
            $this->el($contact, 'ContactIdentifier', $this->texte($nom, 17));
            $this->el($contact, 'ContactName', $this->texte($nom, 200));
            $com = $this->el($cta, 'Communication');
            $this->el($com, 'ComMeansType', $moyen);
            $this->el($com, 'ComAdress', $this->texte((string) $valeur, 500));
        }
    }

    /**
     * Conditions de paiement (facture) : échéance et, si le centre l'a renseigné, virement au RIB.
     *
     * @param  array<string, mixed>  $p
     */
    private function paiement(DOMElement $body, array $p): void
    {
        if ($p['code'] !== 'I-11') {
            return;
        }
        $rib = collect(Centre::current()->infos ?? [])->first(fn (array $i) => mb_strtoupper(trim($i['cle'])) === 'RIB')['valeur'] ?? null;
        $echeance = $p['echeance'] instanceof CarbonInterface ? $p['echeance']->format('d/m/Y') : '';
        $pyt = $this->el($this->el($this->el($body, 'PytSection'), 'PytSectionDetails'), 'Pyt');
        $this->el($pyt, 'PaymentTearmsTypeCode', $rib ? 'I-114' : 'I-112');
        $this->el($pyt, 'PaymentTearmsDescription', $this->texte($rib
            ? __('elfatoora.xml.paiement_rib', ['date' => $echeance, 'rib' => $rib])
            : __('elfatoora.xml.paiement', ['date' => $echeance]), 500));
    }

    private function ligne(DOMElement $section, FactureLigne $l, int $taux): void
    {
        $lin = $this->el($section, 'Lin');
        $this->el($lin, 'ItemIdentifier', (string) $l->position);
        $imd = $this->el($lin, 'LinImd', null, ['lang' => 'fr']);
        $this->el($imd, 'ItemCode', 'L'.$l->position);
        $this->el($imd, 'ItemDescription', $this->texte($l->designation, 500));
        $this->el($this->el($lin, 'LinQty'), 'Quantity', (string) $l->quantite, ['measurementUnit' => $this->texte($l->unite ?: 'UNIT', 8)]);
        $this->taxe($this->el($lin, 'LinTax'), 'I-1602', 'TVA', self::taux($taux), wrap: false);
        $moa = $this->el($lin, 'LinMoa');
        $this->montant($this->el($moa, 'MoaDetails'), 'I-183', $l->prix_unitaire);
        $this->montant($this->el($moa, 'MoaDetails'), 'I-171', $l->montant);
    }

    private function taxe(DOMElement $parent, string $code, string $nom, string $taux, bool $wrap = true): void
    {
        $tax = $wrap ? $this->el($parent, 'Tax') : $parent;
        $this->el($tax, 'TaxTypeName', $nom, ['code' => $code]);
        $this->el($this->el($tax, 'TaxDetails'), 'TaxRate', $taux);
    }

    private function montant(DOMElement $parent, string $code, Money $montant, ?string $lettres = null): void
    {
        $moa = $this->el($parent, 'Moa', null, ['amountTypeCode' => $code, 'currencyCodeList' => 'ISO_4217']);
        $this->el($moa, 'Amount', $montant->toDecimal(), ['currencyIdentifier' => 'TND']);
        if ($lettres) {
            $this->el($moa, 'AmountDescription', $lettres, ['lang' => 'fr']);
        }
    }

    private function reference(DOMElement $parent, string $code, string $valeur, ?CarbonInterface $date): void
    {
        $this->el($parent, 'Reference', $this->texte($valeur, 200), ['refID' => $code]);
        if ($date) {
            $this->date($this->el($parent, 'ReferenceDate'), 'I-31', $date);
        }
    }

    private function date(DOMElement $dtm, string $code, CarbonInterface $date): void
    {
        $this->el($dtm, 'DateText', $date->format('dmy'), ['format' => 'ddMMyy', 'functionCode' => $code]);
    }

    /** Taux en points de base → « 19 », « 7 », « 19.5 ». */
    public static function taux(int $pointsDeBase): string
    {
        return rtrim(rtrim(number_format($pointsDeBase / 100, 2, '.', ''), '0'), '.');
    }

    private function texte(string $valeur, int $max): string
    {
        $v = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]+|\s+/u', ' ', $valeur));

        return mb_substr($v, 0, $max);
    }

    /**
     * @param  array<string, string>  $attributs
     */
    private function el(DOMDocument|DOMElement $parent, string $nom, ?string $texte = null, array $attributs = []): DOMElement
    {
        $el = $this->doc->createElement($nom);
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
