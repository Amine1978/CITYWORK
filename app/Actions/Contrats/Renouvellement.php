<?php

namespace App\Actions\Contrats;

use App\Models\Contrat;

/**
 * Résultat d'un renouvellement : le nouveau contrat et, si le bureau n'a pas pu être
 * reconduit, un avertissement qui nomme le client en conflit.
 */
final readonly class Renouvellement
{
    public function __construct(
        public Contrat $contrat,
        public ?string $avertissement = null,
    ) {}
}
