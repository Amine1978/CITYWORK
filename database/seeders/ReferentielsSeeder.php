<?php

namespace Database\Seeders;

use App\Actions\Clients\CreerClient;
use App\Actions\Contrats\RenouvelerContrat;
use App\Actions\Courrier\EnregistrerCourrier;
use App\Enums\Periode;
use App\Enums\StatutCourrier;
use App\Enums\TypeCourrier;
use App\Models\Bureau;
use App\Models\Client;
use App\Models\Formule;
use App\Services\Reservations;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Formules, bureaux, clients, contrats, réservations et courrier de démonstration.
 * Les dates sont relatives à aujourd'hui pour que la démonstration reste parlante.
 */
class ReferentielsSeeder extends Seeder
{
    public function run(CreerClient $creer, RenouvelerContrat $renouveler, Reservations $reservations, EnregistrerCourrier $courrier): void
    {
        if (Formule::query()->exists()) {
            return;
        }

        $f = [];
        foreach ([
            'dom' => ['Domiciliation', '90', Periode::Mois, 500, false, 'Adresse du siège et gestion du courrier.'],
            'domp' => ['Domiciliation Premium', '1200', Periode::Annee, 500, false, 'Domiciliation, scan du courrier et une demi-journée de salle de réunion par mois.'],
            'cow' => ['Coworking flex', '250', Periode::Mois, 0, false, 'Poste libre en open space, du lundi au samedi.'],
            'bur' => ['Bureau privé', '950', Periode::Mois, 500, true, 'Bureau fermé de 1 à 2 postes.'],
            'duo' => ['Bureau privé duo', '1600', Periode::Mois, 300, true, 'Bureau fermé de 3 à 4 postes.'],
            'sal' => ['Salle de réunion (journée)', '120', Periode::Jour, 0, false, 'Salle de 8 places, écran et visioconférence.'],
        ] as $key => [$nom, $prix, $periode, $maj, $bureau, $desc]) {
            $f[$key] = Formule::query()->create([
                'nom' => $nom, 'prix' => $prix, 'periode' => $periode, 'majoration' => $maj,
                'reserve_bureau' => $bureau, 'description' => $desc,
                'caution_mois' => $bureau ? 2 : 0, // dépôt de garantie : 2 mois pour un bureau privé
            ]);
        }

        $b = [];
        foreach (['Bureau 1', 'Bureau 2', 'Bureau 3', 'Bureau 4', 'Bureau 5', 'Bureau 6', 'Bureau 7', 'Bureau 8'] as $intitule) {
            $b[$intitule] = Bureau::query()->create(['intitule' => $intitule]);
        }

        $t = CarbonImmutable::today();
        $clients = [
            // [raison sociale, contact, MF/CIN, adresse, tél, e-mail, formule, début, fin, bureau, prix négocié]
            ['Atlas Conseil SARL', 'Sami Ben Ali', '1456789/B/A/M/000', '12 rue du Lac Léman, 1053 Tunis', '+216 71 960 111', 'contact@atlas-conseil.tn', 'dom', $t->subMonths(7)->startOfMonth(), null, null, null],
            ['Studio Médina', 'Leila Trabelsi', '1567890/C/A/P/000', '5 rue des Teinturiers, 1008 Tunis', '+216 98 410 222', 'leila@studiomedina.tn', 'cow', $t->subMonths(3)->startOfMonth(), null, null, null],
            ['Nova Digital SUARL', 'Karim Jaziri', '1678901/D/A/M/000', 'Les Berges du Lac, 1053 Tunis', '+216 55 300 333', 'karim@novadigital.tn', 'bur', $t->subMonths(11)->startOfMonth(), $t->addDays(12), 'Bureau 1', null],
            ['Sahel Import', 'Hela Mansour', '1789012/E/A/M/000', 'Avenue de la République, 4000 Sousse', '+216 73 220 444', 'hela.mansour@sahelimport.tn', 'dom', $t->subMonths(13)->startOfMonth(), $t->subDays(9), null, null],
            ['Carthage Legal', 'Me Youssef Gharbi', '1890123/F/A/P/000', '3 rue de Carthage, 2016 Carthage', '+216 71 730 555', 'cabinet@carthagelegal.tn', 'duo', $t->subMonths(5)->startOfMonth(), null, 'Bureau 2', '1500'],
            ['Djerba Tech', 'Amine Ferchichi', '1901234/G/A/M/000', 'Zone touristique, 4180 Djerba', '+216 22 640 666', 'amine@djerbatech.io', 'bur', $t->subMonths(2)->startOfMonth(), null, 'Bureau 3', null],
            ['Medina Design', 'Ines Bouazizi', '09876543', '18 rue de Marseille, 1000 Tunis', '+216 50 777 777', 'ines@medinadesign.tn', 'cow', $t->subMonths(1)->startOfMonth(), null, null, null],
            ['Tunis Data Lab', 'Mehdi Karray', '2012345/H/A/M/000', 'Technopôle El Ghazala, 2088 Ariana', '+216 70 888 888', 'hello@tunisdatalab.tn', 'bur', $t->subMonths(4)->startOfMonth(), null, 'Bureau 4', null],
            ['Olivea Export', 'Rania Chaabane', '2123456/J/A/M/000', 'Route de Gabès km 4, 3000 Sfax', '+216 74 999 999', 'export@olivea.tn', 'domp', $t->subMonths(9)->startOfMonth(), $t->addDays(25), null, null],
            ['Kairouan Textile', 'Fethi Saidi', '2234567/K/A/M/000', 'Zone industrielle, 3100 Kairouan', '+216 77 100 100', 'direction@kairouantextile.tn', 'dom', $t->subMonths(6)->startOfMonth(), null, null, null],
            ['Lac Ventures', 'Sonia Hammami', '2345678/L/A/M/000', 'Immeuble Lac Center, 1053 Tunis', '+216 71 200 200', 'sonia@lacventures.vc', 'duo', $t->addDays(10), null, 'Bureau 5', null],
            ['Hammamet Events', 'Walid Bouslama', '2456789/M/A/P/000', 'Avenue Habib Bourguiba, 8050 Hammamet', '+216 72 300 300', null, 'dom', $t->subMonths(2)->startOfMonth(), null, null, null],
        ];

        $crees = [];
        foreach ($clients as [$nom, $contact, $mf, $adresse, $tel, $email, $formule, $debut, $fin, $bureau, $prix]) {
            $fin ??= $debut->addMonthsNoOverflow(12)->subDay();
            $crees[$nom] = $creer->handle(
                ['raison_sociale' => $nom, 'contact' => $contact, 'identifiant_fiscal' => $mf, 'compte_comptable' => '',
                    'adresse' => $adresse, 'telephone' => $tel, 'email' => $email],
                ['formule_id' => $f[$formule]->id, 'date_debut' => $debut->toDateString(), 'date_fin' => $fin->toDateString(),
                    'bureau_id' => $bureau ? $b[$bureau]->id : null, 'prix_mensuel' => $prix],
            );
        }

        // Historique : Atlas Conseil était déjà client l'année précédente (contrat renouvelé, +5 %).
        $atlas = $crees['Atlas Conseil SARL'];
        $courant = $atlas->contrats()->firstOrFail();
        $courant->update(['date_debut' => $t->subMonths(19)->startOfMonth()->toDateString(), 'date_fin' => $t->subMonths(7)->startOfMonth()->subDay()->toDateString()]);
        $renouveler->handle($courant->refresh(), $t->subMonths(7)->startOfMonth()->subDays(3));

        // Réservations ponctuelles (hors contrat).
        $reservations->reserver($b['Bureau 6'], $crees['Studio Médina'], $t->subDays(3), $t->addDays(4));
        $reservations->reserver($b['Bureau 6'], $crees['Medina Design'], $t->addDays(5), $t->addDays(18));
        $reservations->reserver($b['Bureau 7'], $crees['Kairouan Textile'], $t->addDays(20), $t->addDays(22));

        // Courrier.
        $arrivees = [
            ['Atlas Conseil SARL', TypeCourrier::Recommande, 0, 'Recette des finances de Tunis', false],
            ['Sahel Import', TypeCourrier::Colis, 0, 'Aramex', false],
            ['Kairouan Textile', TypeCourrier::Lettre, 1, 'CNSS', false],
            ['Olivea Export', TypeCourrier::Lettre, 1, 'Banque de Tunisie', false],
            ['Atlas Conseil SARL', TypeCourrier::Lettre, 3, null, true],
            ['Hammamet Events', TypeCourrier::Recommande, 4, 'Tribunal de première instance', false],
            ['Studio Médina', TypeCourrier::Lettre, 6, null, true],
            ['Kairouan Textile', TypeCourrier::Colis, 9, 'Rapid-Poste', true],
        ];
        foreach ($arrivees as [$nom, $type, $jours, $expediteur, $remis]) {
            $c = $courrier->handle($crees[$nom], $type, $t->subDays($jours)->toDateString(), $expediteur);
            if ($remis) {
                $c->update(['statut' => StatutCourrier::Remis, 'remis_le' => $t->subDays(max(0, $jours - 1))->toDateString()]);
            }
        }

        Client::query()->where('raison_sociale', 'Sahel Import')->first()?->update(['notes' => 'Contrat expiré : relancer pour le renouvellement.']);
    }
}
