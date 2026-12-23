<?php

namespace App\Services\ElFatoora\Canal;

use App\Models\Centre;
use App\Models\FactureElectronique;
use App\Services\ElFatoora\Identifiant;
use RuntimeException;
use SoapClient;

/**
 * Web service SOAP El Fatoora (spécifications TTN v4/v5) : saveEfact(login, password, matricule,
 * documentEfact) puis consultEfact(..., efactCriteria). La réponse de saveEfact et la structure
 * des accusés de rejet ne sont pas documentées : la lecture est volontairement tolérante, à
 * confirmer avec l'accès de test TTN (réponses brutes conservées sur la pièce).
 */
class CanalWebService implements Canal
{
    private ?SoapClient $client = null;

    public function deposer(FactureElectronique $piece, string $xmlSigne): string
    {
        $reponse = $this->appeler('saveEfact', ['documentEfact' => $xmlSigne]);
        $texte = trim(is_scalar($reponse) ? (string) $reponse : (string) json_encode($reponse, JSON_UNESCAPED_UNICODE));
        $piece->reponse = mb_substr($texte, 0, 5000);

        // Réponse attendue : l'identifiant de dépôt (idSaveEfact), sinon un message d'erreur.
        if (preg_match('/\b(\d{1,20})\b/', $texte, $m) && ! preg_match('/erreur|error|invalid|refus|rejet/i', $texte)) {
            return $m[1];
        }

        throw new RuntimeException($texte !== '' ? $texte : 'Réponse vide de saveEfact');
    }

    public function consulter(FactureElectronique $piece): ?ResultatTtn
    {
        $critere = $piece->id_depot && ctype_digit($piece->id_depot) ? ['idSaveEfact' => (int) $piece->id_depot] : ['documentNumber' => $piece->numero];
        $reponse = $this->appeler('consultEfact', ['efactCriteria' => $critere]);
        $liste = is_array($reponse) ? $reponse : ($reponse === null ? [] : [$reponse]);
        $efact = $liste[0] ?? null;
        if (! is_object($efact)) {
            return null;
        }

        $acks = $efact->listAcknowlegments ?? [];
        $acks = is_array($acks) ? $acks : [$acks];
        if (! empty($efact->generatedRef)) {
            $xml = isset($efact->xmlContent) ? (string) $efact->xmlContent : '';
            $resultat = $xml !== '' ? ResultatTtn::depuisXmlValide($xml) : null;

            return $resultat && $resultat->valide ? $resultat : new ResultatTtn(true, (string) $efact->generatedRef, xml: $xml ?: null);
        }
        if ($acks !== []) {
            return new ResultatTtn(false, erreurs: array_values(array_map(
                fn ($a) => is_scalar($a) ? (string) $a : (string) json_encode($a, JSON_UNESCAPED_UNICODE), $acks
            )));
        }

        return null; // traitement en cours
    }

    /**
     * @param  array<string, mixed>  $parametres
     */
    private function appeler(string $operation, array $parametres): mixed
    {
        $login = (string) config('citywork.elfatoora.login');
        $password = (string) config('citywork.elfatoora.password');
        $matricule = Identifiant::matricule(Centre::current()->matricule_fiscal)?->valeur;
        if ($login === '' || $password === '' || ! $matricule) {
            throw new RuntimeException(__('elfatoora.problemes.acces'));
        }
        $resultat = $this->client()->__soapCall($operation, [[
            'login' => $login, 'password' => $password, 'matricule' => $matricule,
        ] + $parametres]);

        return is_object($resultat) && property_exists($resultat, 'return') ? $resultat->return : $resultat;
    }

    private function client(): SoapClient
    {
        if (! extension_loaded('soap')) {
            throw new RuntimeException(__('elfatoora.problemes.soap'));
        }
        $options = ['exceptions' => true, 'connection_timeout' => 20, 'cache_wsdl' => WSDL_CACHE_DISK, 'features' => SOAP_SINGLE_ELEMENT_ARRAYS];
        if ($endpoint = config('citywork.elfatoora.endpoint')) {
            $options['location'] = (string) $endpoint;
        }

        return $this->client ??= new SoapClient((string) config('citywork.elfatoora.wsdl'), $options);
    }
}
