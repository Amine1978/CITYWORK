<?php

namespace App\Services\Sauvegardes\Destinations;

/**
 * Destination des copies d'archives.
 */
interface Destination
{
    /**
     * Envoie le fichier et renvoie son identifiant chez la destination (chemin ou id).
     */
    public function envoyer(string $chemin, string $nom): string;

    /**
     * Supprime une copie envoyée précédemment (conservation).
     */
    public function supprimer(string $idDistant): void;

    /**
     * Vérifie l'accès (identifiants, dossier) ; lève une exception avec la raison sinon.
     */
    public function tester(): void;
}
