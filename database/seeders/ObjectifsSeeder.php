<?php

namespace Database\Seeders;

use App\Models\Objectif;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Objectifs de démonstration : l'année en cours et la suivante, en progression régulière.
 */
class ObjectifsSeeder extends Seeder
{
    public function run(): void
    {
        if (Objectif::query()->exists()) {
            return;
        }
        $debut = CarbonImmutable::today()->startOfYear();
        for ($i = 0; $i < 24; $i++) {
            Objectif::query()->create([
                'mois' => $debut->addMonthsNoOverflow($i)->format('Y-m'),
                'ca_ht' => Money::ofMillimes(5_000_000 + $i * 250_000),
                'occupation' => min(95, 60 + $i),
                'nouveaux_clients' => 2,
            ]);
        }
    }
}
