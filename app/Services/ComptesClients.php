<?php

namespace App\Services;

use App\Models\Client;

/**
 * Comptes comptables clients : prochain numéro libre de la série 411NNN.
 */
class ComptesClients
{
    public function suivant(): string
    {
        $prefixe = (string) config('citywork.compte_client_prefixe');

        // 411001 … 411999, puis 4111000 … si la série à 3 chiffres est pleine.
        $minimum = 1;
        for ($largeur = 3; $largeur <= 12 - strlen($prefixe); $largeur++) {
            $max = Client::query()
                ->where('compte_comptable', 'like', $prefixe.str_repeat('_', $largeur))
                ->whereRaw('compte_comptable REGEXP ?', ['^[0-9]+$'])
                ->max('compte_comptable');

            $suivant = max($minimum, $max === null ? 1 : ((int) substr((string) $max, strlen($prefixe))) + 1);

            if ($suivant < 10 ** $largeur) {
                return $prefixe.str_pad((string) $suivant, $largeur, '0', STR_PAD_LEFT);
            }
            $minimum = 10 ** $largeur;
        }

        return $prefixe.random_int(10 ** 8, 10 ** 9 - 1);
    }
}
