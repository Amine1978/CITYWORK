<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\User;
use App\Models\Visiteur;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Visiteurs de démonstration : présents, attendus (annoncés par le client), partis, non venus.
 * Sans avis envoyé (insertion directe).
 */
class VisiteursSeeder extends Seeder
{
    public function run(): void
    {
        if (Visiteur::query()->exists()) {
            return;
        }
        $portail = User::query()->where('email', 'portail@citywork.tn')->first();
        $clients = Client::query()->where('passager', false)->orderBy('id')->limit(4)->pluck('id')->all();
        if ($clients === []) {
            return;
        }
        $accueil = User::query()->where('email', 'accueil@citywork.tn')->value('id');
        $client = fn (int $i) => $clients[$i % count($clients)];
        $portailClient = $portail !== null ? $portail->client_id : null;
        $aujourdhui = CarbonImmutable::today();

        $lignes = [
            // [client, nom, société, motif, statut, jours (0 = aujourd'hui), arrivée, départ, attendu, badge, annoncé]
            [$client(0), 'Sami Trabelsi', 'Beta Industries', 'Rendez-vous commercial', 'present', 0, '09:10', null, null, 1, false],
            [$client(1), 'Leila Ben Salah', 'Cabinet Gamma', 'Entretien', 'parti', 0, '08:40', '09:25', null, 2, false],
            [null, 'Mourad Jlassi', 'Express Livraisons', 'Livraison de fournitures', 'parti', 0, '08:15', '08:20', null, 3, false],
            [$portailClient ?? $client(2), 'Nadia Chaabane', 'Delta Audit', 'Réunion trimestrielle', 'annonce', 0, null, null, '15:00', null, true],
            [$portailClient ?? $client(2), 'Hichem Ayari', null, 'Signature de contrat', 'annonce', 2, null, null, '10:30', null, true],
            [$client(3), 'Ines Mabrouk', 'Studio Ines', 'Présentation', 'parti', -1, '14:00', '15:45', null, 1, false],
            [$client(0), 'Walid Gharbi', null, 'Rendez-vous', 'absent', -2, null, null, '11:00', null, true],
        ];

        foreach ($lignes as [$c, $nom, $societe, $motif, $statut, $jours, $arrivee, $depart, $attendu, $badge, $annonce]) {
            $jour = $aujourdhui->addDays($jours);
            $arrive = $arrivee !== null ? CarbonImmutable::parse($jour->toDateString().' '.$arrivee) : null;
            $attenduLe = $attendu !== null ? CarbonImmutable::parse($jour->toDateString().' '.$attendu) : null;
            $creee = $jour->setTime(7, 0)->subDays($annonce ? 2 : 0);
            Visiteur::query()->forceCreate([
                'client_id' => $c, 'nom' => $nom, 'societe' => $societe, 'motif' => $motif, 'statut' => $statut,
                'piece_type' => $arrive !== null ? 'cin' : null, 'piece_numero' => $arrive !== null ? '0'.random_int(1000000, 9999999) : null,
                'arrive_le' => $arrive, 'parti_le' => $depart !== null ? CarbonImmutable::parse($jour->toDateString().' '.$depart) : null,
                'attendu_le' => $attenduLe, 'badge' => $badge, 'notifie_le' => $arrive !== null && $c !== null ? $arrive : null,
                'annonce_par' => $annonce && $portail !== null ? $portail->id : null,
                'enregistre_par' => $arrive !== null ? $accueil : null, 'created_at' => $creee, 'updated_at' => $creee,
            ]);
        }
    }
}
