<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Demande;
use App\Models\DemandeCategorie;
use App\Models\DemandeMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Demandes de démonstration : à traiter, en retard, en attente du client, résolues et notées.
 * Sans e-mail (insertion directe).
 */
class DemandesSeeder extends Seeder
{
    public function run(): void
    {
        if (Demande::query()->exists()) {
            return;
        }
        $clients = Client::query()->where('passager', false)->orderBy('id')->limit(5)->pluck('id')->all();
        if (count($clients) < 3) {
            return;
        }
        $accueil = User::query()->where('email', 'accueil@citywork.tn')->value('id');
        $categorie = fn (string $debut) => DemandeCategorie::query()->where('nom', 'like', $debut.'%')->firstOrFail();
        $now = CarbonImmutable::now();

        $lignes = [
            // [client, catégorie, titre, lieu, statut, créée il y a (heures), description, réponses du centre, note]
            [0, 'Internet', 'Wi-Fi coupé dans le bureau', 'Bureau 3', 'nouvelle', 1, 'Plus de connexion depuis ce matin sur tous nos postes.', [], null],
            [1, 'Climatisation', 'Climatisation trop bruyante', 'Bureau 5', 'en_cours', 12, 'Le climatiseur fait un bruit fort depuis hier.', ['Nous avons contacté le technicien, passage prévu demain matin.'], null],
            [2, 'Badge', 'Badge perdu', null, 'attente', 30, 'Un de nos collaborateurs a perdu son badge d’accès.', ['Pouvez-vous nous indiquer le nom du collaborateur pour désactiver le badge ?'], null],
            [0, 'Ménage', 'Corbeilles non vidées', 'Bureau 3', 'nouvelle', 40, 'Les corbeilles n’ont pas été vidées depuis deux jours.', [], null],
            [1, 'Imprimante', 'Bourrage papier copieur', 'Espace impression', 'fermee', 120, 'Le copieur affiche un bourrage papier.', ['Le bourrage est retiré, le copieur fonctionne.'], 5],
            [2, 'Mobilier', 'Chaise cassée', 'Bureau 7', 'resolue', 70, 'Une chaise de bureau a un pied cassé.', ['La chaise a été remplacée.'], null],
        ];

        foreach ($lignes as [$c, $cat, $titre, $lieu, $statut, $heures, $description, $reponses, $note]) {
            $categ = $categorie($cat);
            $cree = $now->subHours($heures);
            $resolue = $cree->addHours(min($categ->delai_heures, 6));
            $finie = in_array($statut, ['resolue', 'fermee'], true);
            $demande = Demande::query()->forceCreate([
                'client_id' => $clients[$c], 'categorie_id' => $categ->id, 'titre' => $titre, 'description' => $description,
                'lieu' => $lieu, 'priorite' => $categ->priorite, 'statut' => $statut, 'origine' => $c === 1 ? 'accueil' : 'portail',
                'echeance' => $cree->addHours($categ->delai_heures),
                'assignee_id' => $statut === 'nouvelle' ? null : $accueil,
                'prise_en_charge_le' => $statut === 'nouvelle' ? null : $cree->addHour(),
                'resolue_le' => $finie ? $resolue : null, 'fermee_le' => $statut === 'fermee' ? $resolue->addHours(2) : null,
                'note' => $note, 'cree_par' => $accueil, 'created_at' => $cree, 'updated_at' => $cree,
            ]);
            foreach ($reponses as $i => $texte) {
                DemandeMessage::query()->forceCreate([
                    'demande_id' => $demande->id, 'user_id' => $accueil,
                    'contenu' => $texte, 'created_at' => $cree->addHours($i + 2), 'updated_at' => $cree->addHours($i + 2),
                ]);
            }
        }
    }
}
