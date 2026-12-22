<?php

namespace Database\Seeders;

use App\Enums\Creneau;
use App\Models\Client;
use App\Models\Formule;
use App\Models\Salle;
use App\Services\ComptesClients;
use App\Services\SallesReunion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Salles de réunion de démonstration : deux salles, forfait inclus sur la Domiciliation
 * Premium et le Bureau privé duo, réservations à venir (dont une incluse au forfait,
 * une prise sur le portail et une d'un visiteur passager) et réservations passées à facturer.
 */
class SallesSeeder extends Seeder
{
    public function run(SallesReunion $salles, ComptesClients $comptes): void
    {
        if (Salle::query()->exists()) {
            return;
        }

        Formule::query()->where('nom', 'Domiciliation Premium')->update(['demi_journees_incluses' => 1]);
        Formule::query()->where('nom', 'Bureau privé duo')->update(['demi_journees_incluses' => 2]);

        $carthage = Salle::query()->create([
            'nom' => 'Salle Carthage', 'capacite' => 8, 'equipements' => 'Écran 65", visioconférence, tableau blanc',
            'tarif_demi_journee' => '70', 'tarif_journee' => '120',
        ]);
        $medina = Salle::query()->create([
            'nom' => 'Salle Médina', 'capacite' => 4, 'equipements' => 'Écran, tableau blanc',
            'tarif_demi_journee' => '45', 'tarif_journee' => '80',
        ]);

        $client = fn (string $nom) => Client::query()->where('raison_sociale', $nom)->firstOrFail();
        $passager = Client::query()->create([
            'raison_sociale' => 'Hamza Riahi (formation)', 'telephone' => '+216 98 123 456', 'email' => 'hamza.riahi@example.tn',
            'compte_comptable' => $comptes->suivant(), 'passager' => true,
        ]);

        // Réservations passées : le service refuse le passé, on les crée sous une date simulée.
        $t = CarbonImmutable::today();
        $passe = $t->subDays(6)->startOfWeek()->addDay(); // un mardi récent
        CarbonImmutable::setTestNow($passe->subDay()->setTime(9, 0));
        $salles->reserver($carthage, $client('Atlas Conseil SARL'), $passe, Creneau::Journee, ['objet' => 'Comité de direction', 'participants' => 7]);
        $salles->reserver($medina, $passager, $passe, Creneau::Matin, ['objet' => 'Entretiens de recrutement', 'participants' => 3]);
        CarbonImmutable::setTestNow();

        // Semaine en cours et suivante.
        $lundi = $t->startOfWeek()->addWeek();
        $a = fn (int $j) => $lundi->addDays($j);
        $salles->reserver($carthage, $client('Carthage Legal'), $a(0), Creneau::Matin, ['objet' => 'Réunion clients', 'participants' => 5]);
        $salles->reserver($carthage, $client('Tunis Data Lab'), $a(1), Creneau::Journee, ['objet' => 'Atelier data', 'participants' => 8, 'origine' => 'portail']);
        $salles->reserver($medina, $client('Studio Médina'), $a(1), Creneau::ApresMidi, ['objet' => 'Shooting produit', 'participants' => 3]);
        $salles->reserver($carthage, $passager, $a(3), Creneau::ApresMidi, ['objet' => 'Formation Excel', 'participants' => 8]);
        $salles->reserver($medina, $client('Djerba Tech'), $a(4), Creneau::Matin, ['objet' => 'Sprint review', 'participants' => 4]);
        if ($kt = Client::query()->where('raison_sociale', 'Kairouan Textile')->first()) {
            $salles->reserver($medina, $kt, $a(2), Creneau::Matin, ['objet' => 'Rendez-vous fournisseur', 'participants' => 2, 'origine' => 'portail']);
        }
    }
}
