<?php

namespace App\Services\Sauvegardes;

/**
 * Export et import de la base de données (fichier SQL).
 */
interface BaseDeDonnees
{
    /**
     * Écrit la base dans le fichier SQL et renvoie le nombre de tables.
     */
    public function exporter(string $fichier): int;

    /**
     * Rejoue un fichier SQL dans la base (restauration).
     */
    public function importer(string $fichier): void;
}
