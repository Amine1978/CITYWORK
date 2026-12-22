<?php

namespace Database\Factories;

use App\Models\Bureau;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bureau>
 */
class BureauFactory extends Factory
{
    public function definition(): array
    {
        return [
            'intitule' => 'Bureau '.fake()->unique()->numberBetween(1, 9999),
        ];
    }
}
