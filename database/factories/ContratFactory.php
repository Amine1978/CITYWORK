<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Contrat;
use App\Models\Formule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contrat>
 */
class ContratFactory extends Factory
{
    public function definition(): array
    {
        $debut = today()->startOfMonth();

        return [
            'client_id' => Client::factory(),
            'formule_id' => Formule::factory(),
            'date_debut' => $debut,
            'date_fin' => $debut->addMonthsNoOverflow(12)->subDay(),
            'statut' => 'actif',
        ];
    }
}
