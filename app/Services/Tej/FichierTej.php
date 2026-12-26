<?php

namespace App\Services\Tej;

use App\Models\Centre;
use App\Services\ElFatoora\Identifiant;
use App\Support\RetenueSource;
use App\Support\Tej;
use DomainException;
use DOMDocument;
use DOMElement;

/**
 * Fichier XML des certificats de retenue à la source, contrôlé avec les schémas officiels
 * (resources/tej, TEJDeclarationRS_v1.0.xsd).
 */
final class FichierTej
{
    private DOMDocument $doc;

    /** Matricule du centre (7 chiffres et la clé), ou null s'il est absent ou invalide. */
    public static function matricule(): ?string
    {
        $id = Identifiant::matricule(Centre::current()->matricule_fiscal);

        return $id === null ? null : substr($id->valeur, 0, 8);
    }

    public static function nom(string $mois, int $acte): string
    {
        return self::matricule().'-'.$mois.'-'.$acte.'.xml';
    }

    /**
     * @param  list<CertificatTej>  $ajouter
     * @param  list<CertificatTej>  $modifier
     * @param  list<string>  $annuler  références
     */
    public function xml(string $mois, int $acte, array $ajouter, array $modifier = [], array $annuler = []): string
    {
        $matricule = self::matricule() ?? throw new DomainException(__('tej.errors.centre'));
        $this->doc = new DOMDocument('1.0', 'UTF-8');
        $this->doc->formatOutput = true;
        $racine = $this->doc->createElement('DeclarationsRS');
        $racine->setAttribute('VersionSchema', '1.0');
        $this->doc->appendChild($racine);

        $this->ajouter($racine, 'Declarant', ['TypeIdentifiant' => '1', 'Identifiant' => $matricule,
            'CategorieContribuable' => CertificatTej::personne(Centre::current()->matricule_fiscal, null) ?? 'PM']);
        [$annee, $m] = explode('-', $mois);
        $this->ajouter($racine, 'ReferenceDeclaration', ['ActeDepot' => (string) $acte, 'AnneeDepot' => $annee, 'MoisDepot' => $m]);

        foreach (['AjouterCertificats' => $ajouter, 'ModifierCertificats' => $modifier] as $bloc => $certificats) {
            if ($certificats !== []) {
                $parent = $this->ajouter($racine, $bloc);
                array_walk($certificats, fn (CertificatTej $c) => $this->certificat($parent, $c));
            }
        }
        if ($annuler !== []) {
            $parent = $this->ajouter($racine, 'AnnulerCertificats');
            array_walk($annuler, fn (string $ref) => $this->ajouter($parent, 'Certificat', ['Ref_certif_chez_declarant' => $ref]));
        }

        $xml = (string) $this->doc->saveXML();
        $erreurs = self::erreurs($xml);
        if ($erreurs !== []) {
            throw new DomainException(__('tej.errors.schema', ['detail' => $erreurs[0]]));
        }

        return $xml;
    }

    private function certificat(DOMElement $parent, CertificatTej $c): void
    {
        $f = $c->fournisseur();
        $id = $c->identifiant;
        if ($f === null || $id === null || $c->problemes !== []) {
            throw new DomainException(__('tej.errors.incomplet'));
        }
        $cert = $this->ajouter($parent, 'Certificat');

        $benef = $this->ajouter($cert, 'Beneficiaire');
        $taxpayer = $this->ajouter($benef, 'IdTaxpayer');
        if ($id->type === Identifiant::CIN) {
            $this->ajouter($taxpayer, 'CIN', ['TypeIdentifiant' => '2', 'Identifiant' => $id->valeur,
                'DateNaissance' => (string) $f->date_naissance?->format('d/m/Y'), 'CategorieContribuable' => 'PP']);
        } else {
            $this->ajouter($taxpayer, 'MatriculeFiscal', ['TypeIdentifiant' => '1', 'Identifiant' => substr($id->valeur, 0, 8), 'CategorieContribuable' => (string) $c->personne]);
        }
        $this->champs($benef, ['Resident' => '1', 'NometprenonOuRaisonsociale' => Tej::texte($f->nom), 'Adresse' => Tej::texte($f->adresse)]);
        $this->ajouter($benef, 'InfosContact', ['AdresseMail' => (string) $f->email, 'NumTel' => Tej::texte($f->telephone)]);

        $this->champs($cert, ['DatePayement' => $c->date()->format('d/m/Y'), 'Ref_certif_chez_declarant' => $c->reference()]);

        $p = $c->paiement;
        $surTva = $p->rs_base === RetenueSource::TVA;
        $liste = $this->ajouter($cert, 'ListeOperations');
        foreach ($c->operations as $o) {
            $op = $this->ajouter($liste, 'Operation', [
                'AnneeFacturation' => $p->depense->date->format('Y'), 'CNPC' => '0', 'P_Charge' => '0', 'MontantHT' => (string) $o['ht']->millimes,
                'TauxRS' => $surTva ? '0' : Tej::decimal((int) $p->rs_taux), 'TauxTVA' => Tej::decimal($o['taux_tva']), 'MontantTVA' => (string) $o['tva']->millimes,
                'MontantTTC' => (string) $o['ttc']->millimes, 'MontantRS' => (string) $o['rs']->millimes,
            ]);
            $op->setAttribute('IdTypeOperation', (string) $p->rs_code);
            if ($surTva) {
                $this->champs($op, ['TaxeAdditionnelle' => (string) $o['taxe']->millimes]);
                $taxe = $op->lastChild;
                if ($taxe instanceof DOMElement) {
                    $taxe->setAttribute('Code', 'RSTVA25');
                    $taxe->setAttribute('Taux', '25');
                }
            }
            $this->champs($op, ['MontantNetServi' => (string) $o['net']->millimes]);
        }

        $total = $this->ajouter($cert, 'TotalPayement', [
            'TotalMontantHT' => (string) $c->total('ht')->millimes, 'TotalMontantTVA' => (string) $c->total('tva')->millimes,
            'TotalMontantTTC' => (string) $c->total('ttc')->millimes, 'TotalMontantRS' => (string) $c->total('rs')->millimes,
        ]);
        if ($surTva) {
            $taxe = $this->ajouter($this->ajouter($total, 'TotalTaxes'), 'TotalTaxeAdditionnelle');
            $taxe->setAttribute('Code', 'RSTVA25');
            $taxe->setAttribute('Montant', (string) $c->total('taxe')->millimes);
        }
        $this->champs($total, ['TotalMontantNetServi' => (string) $c->total('net')->millimes]);
    }

    /**
     * @param  array<string, string>  $champs
     */
    private function ajouter(DOMElement $parent, string $nom, array $champs = []): DOMElement
    {
        $el = $this->doc->createElement($nom);
        $parent->appendChild($el);
        $this->champs($el, $champs);

        return $el;
    }

    /**
     * @param  array<string, string>  $champs
     */
    private function champs(DOMElement $parent, array $champs): void
    {
        foreach ($champs as $nom => $valeur) {
            $el = $this->doc->createElement($nom);
            $el->appendChild($this->doc->createTextNode($valeur));
            $parent->appendChild($el);
        }
    }

    /**
     * @return list<string> erreurs du schéma officiel (vide si conforme)
     */
    public static function erreurs(string $xml): array
    {
        $precedent = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $doc = new DOMDocument;
            $ok = $xml !== '' && $doc->loadXML($xml) && $doc->schemaValidate(resource_path('tej/TEJDeclarationRS_v1.0.xsd'));

            return $ok ? [] : (array_map(fn ($e) => trim($e->message), libxml_get_errors()) ?: ['XML']);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($precedent);
        }
    }
}
