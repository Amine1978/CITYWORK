<?php

use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\Role;
use App\Models\Client;
use App\Models\Contrat;
use App\Models\DossierPiece;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\PieceType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

/*
| Tests Feature : base MySQL citywork_test réinitialisée (RefreshDatabase) avec les rôles.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        $this->seed(RolesAndPermissionsSeeder::class);
    })
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/**
 * Crée un utilisateur vérifié et actif avec le rôle donné.
 */
function userWithRole(Role $role, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role->value);

    return $user;
}

/**
 * Émet la facture d'abonnement du mois courant pour un nouveau contrat
 * (formule mensuelle au prix donné, en millimes).
 */
function factureAbonnement(int $prixMillimes = 90_000, array $contrat = []): Facture
{
    $formule = Formule::factory()->create(['prix' => $prixMillimes]);
    $c = Contrat::factory()->create(['formule_id' => $formule->id] + $contrat);

    return app(FacturerAbonnements::class)->facturer($c, CarbonImmutable::today());
}

/**
 * Dossier de domiciliation complet : une pièce validée pour chaque pièce obligatoire
 * demandée à ce client (sans fichier réel).
 */
function dossierComplet(int|Client $client): void
{
    $client = $client instanceof Client ? $client : Client::query()->findOrFail($client);
    foreach (PieceType::query()->pourClient($client)->where('obligatoire', true)->get() as $type) {
        DossierPiece::query()->create([
            'client_id' => $client->id, 'piece_type_id' => $type->id, 'fichier' => 'dossiers/test.pdf', 'nom_original' => 'piece.pdf',
            'mime' => 'application/pdf', 'taille' => 1000, 'statut' => DossierPiece::VALIDEE, 'valide_le' => now(),
        ]);
    }
}

/**
 * Texte brut d'un fichier Word (.docx) : contenu de word/document.xml sans balises,
 * espaces (y compris insécables) ramenées à une espace simple.
 */
function docxTexte(string $chemin): string
{
    $zip = new ZipArchive;
    expect($zip->open($chemin))->toBeTrue();
    $xml = (string) $zip->getFromName('word/document.xml');
    $zip->close();

    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('</w:p>', ' </w:p>', $xml)), ENT_QUOTES | ENT_XML1, 'UTF-8')));
}

/**
 * Fichier servi par une réponse de téléchargement (BinaryFileResponse).
 */
function fichierTelecharge(TestResponse $response): string
{
    $base = $response->baseResponse;
    expect($base)->toBeInstanceOf(BinaryFileResponse::class);

    return $base->getFile()->getPathname();
}
