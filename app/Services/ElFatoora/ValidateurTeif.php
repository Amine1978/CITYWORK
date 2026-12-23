<?php

namespace App\Services\ElFatoora;

use DOMDocument;

/**
 * Contrôle de structure du XML TEIF avec le schéma 1.8.9 ramené à XSD 1.0 (libxml ne lit pas
 * XSD 1.1) ; les assertions retirées (matricule, CIN) sont vérifiées par Identifiant.
 */
class ValidateurTeif
{
    /**
     * @return list<string> erreurs (vide si le document est conforme)
     */
    public function erreurs(string $xml): array
    {
        $doc = new DOMDocument;
        $precedent = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (trim($xml) === '' || ! $doc->loadXML($xml)) {
                return $this->messages() ?: ['XML vide'];
            }
            // La signature (ds:Signature) n'est pas couverte par le schéma sans signature.
            foreach (iterator_to_array($doc->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#', 'Signature')) as $sig) {
                $sig->parentNode?->removeChild($sig);
            }

            return $doc->schemaValidate(resource_path('elfatoora/teif-1.8.9-xsd10.xsd')) ? [] : $this->messages();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($precedent);
        }
    }

    /**
     * @return list<string>
     */
    private function messages(): array
    {
        return array_map(fn ($e) => trim($e->message).' (ligne '.$e->line.')', libxml_get_errors());
    }
}
