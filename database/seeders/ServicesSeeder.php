<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Service;
use App\Services\Consommations;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Catalogue de services de démonstration et quelques consommations à facturer.
 */
class ServicesSeeder extends Seeder
{
    public function run(Consommations $consommations): void
    {
        if (Service::query()->exists()) {
            return;
        }

        $catalogue = [
            ['Impression noir et blanc A4', 'page', '0,200'],
            ['Impression couleur A4', 'page', '1,000'],
            ['Photocopie', 'page', '0,150'],
            ['Numérisation', 'page', '0,100'],
            ['Nettoyage du bureau', 'heure', '15,000'],
            ['Pause café', 'personne', '4,500'],
            ['Plateau déjeuner', 'personne', '18,000'],
            ['Envoi recommandé', 'forfait', '6,000'],
        ];
        $services = [];
        foreach ($catalogue as [$nom, $unite, $prix]) {
            $services[$nom] = Service::query()->create(['nom' => $nom, 'unite' => $unite, 'prix_unitaire' => Money::parse($prix)]);
        }

        $clients = Client::query()->whereHas('contrats')->orderBy('id')->limit(4)->get();
        $jour = CarbonImmutable::today();
        $saisies = [
            [0, 'Impression noir et blanc A4', 120, 2], [0, 'Pause café', 8, 5], [0, 'Impression couleur A4', 15, 9],
            [1, 'Photocopie', 60, 3], [1, 'Nettoyage du bureau', 2, 6],
            [2, 'Plateau déjeuner', 6, 4], [2, 'Pause café', 12, 4],
            [3, 'Envoi recommandé', 1, 1],
        ];
        foreach ($saisies as [$i, $nom, $quantite, $ilYa]) {
            if ($client = $clients->get($i)) {
                $consommations->enregistrer([
                    'client_id' => $client->id,
                    'service_id' => $services[$nom]->id,
                    'date' => $jour->subDays($ilYa)->toDateString(),
                    'quantite' => $quantite,
                ]);
            }
        }
    }
}
