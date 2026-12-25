<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Formule;
use App\Models\Prospect;
use App\Models\ProspectActivite;
use App\Models\User;
use App\Models\Visite;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Prospects de démonstration à toutes les étapes, avec visites, tâches et historique.
 */
class ProspectsSeeder extends Seeder
{
    public function run(): void
    {
        if (Prospect::query()->where('etape', '!=', 'gagne')->exists() && Prospect::query()->where('etape', 'gagne')->exists()) {
            return;
        }
        $accueil = User::query()->where('email', 'accueil@citywork.tn')->value('id');
        $admin = User::query()->where('email', 'admin@citywork.tn')->value('id');
        $formule = fn (string $nom) => Formule::query()->where('nom', $nom)->value('id');
        $now = CarbonImmutable::now();

        $lignes = [
            ['Yassine Ben Salah', 'NovaSoft SARL', 'y.bensalah@novasoft.tn', '+216 98 112 334', 'site_web', 'Bureau privé', 'nouveau', 2, 0],
            ['Meriem Gharbi', null, 'meriem.gharbi@gmail.com', '+216 22 450 781', 'instagram', 'Coworking flex', 'nouveau', 1, 0],
            ['Karim Jaziri', 'Jaziri Conseil', 'k.jaziri@jaziri-conseil.tn', '+216 55 300 120', 'formulaire', 'Domiciliation', 'nouveau', 0, 0],
            ['Sonia Trabelsi', 'Atelier Sfax Design', 'sonia@atelier-design.tn', '+216 97 665 210', 'bouche_a_oreille', 'Bureau privé duo', 'contacte', 5, 0],
            ['Hatem Mansour', 'Mansour Import-Export', 'h.mansour@mie.tn', '+216 20 778 900', 'telephone', 'Domiciliation Premium', 'contacte', 4, 0],
            ['Ines Bouaziz', 'GreenTech Tunisie', 'ines.bouaziz@greentech.tn', '+216 50 210 455', 'linkedin', 'Bureau privé', 'visite_prevue', 6, 2],
            ['Walid Kefi', null, 'walid.kefi@outlook.com', '+216 93 004 512', 'google', 'Coworking flex', 'visite_prevue', 3, 1],
            ['Amira Chaabane', 'Chaabane Avocats', 'a.chaabane@avocats.tn', '+216 71 455 600', 'partenaire', 'Bureau privé duo', 'visite_faite', 9, -2],
            ['Fares Haddad', 'DataLab', 'fares@datalab.tn', '+216 26 888 140', 'salon', 'Bureau privé', 'devis_envoye', 14, -6],
            ['Rania Messaoudi', 'Studio Lumière', 'rania@studio-lumiere.tn', '+216 52 330 019', 'facebook', 'Coworking flex', 'perdu', 30, -20],
            ['Mehdi Zouari', 'Zouari Logistique', 'm.zouari@zlog.tn', '+216 98 700 456', 'site_web', 'Domiciliation', 'perdu', 45, -38],
        ];

        foreach ($lignes as $i => [$nom, $societe, $email, $tel, $source, $f, $etape, $age, $visiteJours]) {
            $cree = $now->subDays($age)->setTime(9 + $i % 7, 15);
            $p = Prospect::query()->create([
                'nom' => $nom, 'societe' => $societe, 'email' => $email, 'telephone' => $tel, 'source' => $source,
                'formule_id' => $formule($f), 'postes' => in_array($f, ['Bureau privé', 'Bureau privé duo'], true) ? ($f === 'Bureau privé duo' ? 2 : 1) : null,
                'date_souhaitee' => $now->addDays(20 + $i * 3)->startOfMonth()->toDateString(),
                'budget' => $f === 'Bureau privé' ? Money::ofMillimes(650_000) : null,
                'besoin' => $i % 3 === 0 ? 'Cherche un espace calme, accès 7j/7, parking si possible.' : null,
                'etape' => $etape, 'position' => $i + 1,
                'conseiller_id' => $i % 2 === 0 ? $accueil : $admin,
                'motif_perte' => $etape === 'perdu' ? ($i % 2 === 0 ? 'prix' : 'sans_reponse') : null,
                'perdu_le' => $etape === 'perdu' ? $now->subDays(5) : null,
                'consentement' => $source === 'formulaire',
            ]);
            $p->forceFill(['created_at' => $cree, 'updated_at' => $cree])->saveQuietly();
            ProspectActivite::query()->forceCreate(['prospect_id' => $p->id, 'type' => $source === 'formulaire' ? 'formulaire' : 'note',
                'contenu' => __('prospects.activites.cree', ['source' => $p->sourceLabel()]), 'user_id' => $accueil, 'created_at' => $cree, 'updated_at' => $cree]);
            if ($etape !== 'nouveau') {
                ProspectActivite::query()->forceCreate(['prospect_id' => $p->id, 'type' => 'appel',
                    'contenu' => 'Premier appel : besoin confirmé, envoi de la plaquette tarifaire.', 'user_id' => $p->conseiller_id,
                    'created_at' => $cree->addDay(), 'updated_at' => $cree->addDay()]);
            }
            if ($visiteJours !== 0) {
                $debut = $now->addDays($visiteJours)->setTime(10 + $i % 5, $i % 2 ? 30 : 0);
                Visite::query()->create([
                    'prospect_id' => $p->id, 'debut' => $debut, 'duree_minutes' => 30, 'conseiller_id' => $p->conseiller_id,
                    'statut' => $visiteJours > 0 ? 'prevue' : 'faite',
                    'compte_rendu' => $visiteJours > 0 ? null : 'Visite des bureaux du 2e étage, très intéressé par la terrasse. Attend un devis sur 12 mois.',
                    'confirmation_envoyee_le' => $debut->subDays(2),
                ]);
            }
            if (in_array($etape, ['nouveau', 'contacte', 'visite_faite', 'devis_envoye'], true)) {
                ProspectActivite::query()->forceCreate(['prospect_id' => $p->id, 'type' => 'tache',
                    'contenu' => match ($etape) {
                        'nouveau' => 'Rappeler suite à la demande',
                        'contacte' => 'Proposer une date de visite',
                        'visite_faite' => 'Envoyer le devis',
                        default => 'Relancer pour la signature',
                    },
                    'echeance' => $i % 3 === 0 ? $now->subDay()->setTime(10, 0) : $now->addDays($i % 4)->setTime(11, 0),
                    'user_id' => $p->conseiller_id]);
            }
        }

        // Deux prospects gagnés, rattachés à des clients existants (statistiques de conversion).
        foreach (Client::query()->where('passager', false)->latest('id')->limit(2)->get() as $j => $client) {
            $cree = $now->subDays(60 + $j * 25);
            $p = Prospect::query()->create([
                'nom' => $client->contact ?: $client->raison_sociale, 'societe' => $client->contact ? $client->raison_sociale : null,
                'email' => $client->email, 'telephone' => $client->telephone, 'source' => $j === 0 ? 'site_web' : 'bouche_a_oreille',
                'etape' => 'gagne', 'client_id' => $client->id, 'gagne_le' => $cree->addDays(12 + $j * 6), 'conseiller_id' => $accueil,
            ]);
            $p->forceFill(['created_at' => $cree, 'updated_at' => $cree->addDays(12)])->saveQuietly();
            ProspectActivite::query()->forceCreate(['prospect_id' => $p->id, 'type' => 'etape', 'user_id' => $accueil,
                'contenu' => __('prospects.activites.gagne', ['client' => $client->raison_sociale, 'compte' => $client->compte_comptable])]);
        }
    }
}
