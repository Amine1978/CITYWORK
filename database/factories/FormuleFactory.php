<?php

namespace Database\Factories;

use App\Enums\Periode;
use App\Models\Formule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Formule>
 */
class FormuleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nom' => 'Formule '.fake()->unique()->bothify('??-###'),
            'prix' => fake()->numberBetween(50, 900) * 1000,
            'periode' => Periode::Mois,
            'majoration' => 0,
            'reserve_bureau' => false,
        ];
    }

    public function avecBureau(): static
    {
        return $this->state(['reserve_bureau' => true]);
    }

    public function majoration(int $basisPoints): static
    {
        return $this->state(['majoration' => $basisPoints]);
    }
}
