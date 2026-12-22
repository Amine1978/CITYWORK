<?php

namespace Database\Factories;

use App\Enums\TypeCourrier;
use App\Models\Client;
use App\Models\Courrier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Courrier>
 */
class CourrierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'type' => fake()->randomElement(TypeCourrier::cases()),
            'recu_le' => today(),
            'statut' => 'recu',
        ];
    }

    public function remis(): static
    {
        return $this->state(['statut' => 'remis', 'remis_le' => today()]);
    }
}
