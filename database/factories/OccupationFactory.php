<?php

namespace Database\Factories;

use App\Models\Bureau;
use App\Models\Client;
use App\Models\Occupation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Occupation>
 */
class OccupationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'bureau_id' => Bureau::factory(),
            'client_id' => Client::factory(),
            'du' => today(),
            'au' => today()->addMonths(3),
        ];
    }
}
