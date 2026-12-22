<?php

namespace App\Support\Charte;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Nettoie un SVG téléversé : ni script, ni gestionnaire d'événement, ni contenu étranger,
 * ni lien externe. Renvoie null si le fichier n'est pas un SVG lisible.
 */
final class NettoyeurSvg
{
    private const INTERDITS = ['script', 'foreignObject', 'iframe', 'object', 'embed', 'audio', 'video', 'animate', 'set', 'animateTransform', 'animateMotion', 'handler', 'listener'];

    public function nettoyer(string $contenu): ?string
    {
        if (stripos($contenu, '<!ENTITY') !== false || stripos($contenu, '<!DOCTYPE') !== false) {
            return null; // entités XML : refusées (expansion, XXE)
        }

        $dom = new DOMDocument;
        $ancien = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($contenu, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($ancien);
        if (! $ok || $dom->documentElement?->localName !== 'svg') {
            return null;
        }

        $xpath = new DOMXPath($dom);
        foreach (self::INTERDITS as $balise) {
            foreach (iterator_to_array($xpath->query('//*[local-name()="'.$balise.'"]') ?: []) as $noeud) {
                $noeud->parentNode?->removeChild($noeud);
            }
        }

        foreach (iterator_to_array($xpath->query('//*') ?: []) as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }
            foreach (iterator_to_array($element->attributes ?? []) as $attribut) {
                $nom = strtolower($attribut->nodeName);
                $valeur = strtolower(preg_replace('/\s+/', '', $attribut->nodeValue ?? '') ?? '');
                $lien = in_array($nom, ['href', 'xlink:href', 'src'], true);
                if (str_starts_with($nom, 'on')
                    || ($lien && ! str_starts_with($valeur, '#') && ! str_starts_with($valeur, 'data:image/png') && ! str_starts_with($valeur, 'data:image/jpeg'))
                    || str_contains($valeur, 'javascript:')
                    || ($nom === 'style' && (str_contains($valeur, 'url(') || str_contains($valeur, 'expression(')))) {
                    $element->removeAttribute($attribut->nodeName);
                }
            }
        }

        return $dom->saveXML($dom->documentElement) ?: null;
    }
}
