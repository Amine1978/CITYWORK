<?php

namespace Database\Factories;

use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'raison_sociale' => fake()->unique()->company(),
            'contact' => fake()->name(),
            'identifiant_fiscal' => fake()->numerify('#######').'/'.fake()->randomElement(str_split('ABCDEFGHJKLMNPQRSTVWXYZ')).'/A/M/000',
            'compte_comptable' => '411'.fake()->unique()->numberBetween(100, 999), // 411001-411099 laissés aux tests qui les fixent
            'adresse' => fake()->streetAddress().', Tunis',
            'telephone' => '+216 '.fake()->numerify('## ### ###'),
            'email' => fake()->unique()->safeEmail(),
        ];
    }
}
