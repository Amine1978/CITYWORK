<?php

namespace App\Services\ElFatoora\Canal;

use App\Models\FactureElectronique;
use App\Services\ElFatoora\Signature\XadesSignataire;
use App\Services\ElFatoora\ValidateurTeif;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;
use DOMDocument;
use Illuminate\Support\Str;

/**
 * Imitation de TTN, sans compte : contrôle du schéma et de la signature, puis ajout du bloc
 * RefTtnVal (référence unique, date, QR code PNG) comme dans une réponse réelle.
 * Les références produites commencent par « 9 » : elles ne sont pas des références TTN.
 */
class CanalSimulation implements Canal
{
    public function __construct(private readonly ValidateurTeif $validateur, private readonly XadesSignataire $signataire) {}

    public function deposer(FactureElectronique $piece, string $xmlSigne): string
    {
        return 'SIM-'.Str::upper(Str::random(12));
    }

    public function consulter(FactureElectronique $piece): ResultatTtn
    {
        $xml = (string) $piece->xml;
        $erreurs = [...$this->validateur->erreurs($xml), ...array_map(fn (string $a) => 'Signature : '.$a, $this->signataire->verifier($xml))];
        if ($erreurs !== []) {
            return new ResultatTtn(false, erreurs: $erreurs);
        }

        $maintenant = CarbonImmutable::now('Africa/Tunis')->startOfMinute();
        $reference = '9'.$maintenant->format('ymdHi').str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT).str_pad((string) $piece->id, 8, '0', STR_PAD_LEFT);
        $qr = base64_encode((new Writer(new GDLibRenderer(180, 1)))->writeString(
            'SIMULATION EL FATOORA | '.$reference.' | '.$piece->numero
        ));

        $doc = new DOMDocument;
        $doc->loadXML($xml);
        $racine = $doc->documentElement;
        $bloc = $doc->createElement('RefTtnVal');
        $ref = $doc->createElement('ReferenceTTN', $reference);
        $ref->setAttribute('refID', 'I-88');
        $bloc->appendChild($ref);
        $date = $doc->createElement('ReferenceDate');
        $texte = $doc->createElement('DateText', $maintenant->format('dmyHi'));
        $texte->setAttribute('format', 'ddMMyyHHmm');
        $texte->setAttribute('functionCode', 'I-37');
        $date->appendChild($texte);
        $bloc->appendChild($date);
        $bloc->appendChild($doc->createElement('ReferenceCEV', $qr));
        // Comme TTN : RefTtnVal avant les signatures (la signature fournisseur l'exclut).
        $signature = $doc->getElementsByTagNameNS(XadesSignataire::DS, 'Signature')->item(0);
        $racine?->insertBefore($bloc, $signature);

        return ResultatTtn::depuisXmlValide((string) $doc->saveXML());
    }
}
