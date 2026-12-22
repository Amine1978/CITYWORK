<?php

use App\Actions\Facturation\FacturerAbonnements;
use App\Enums\Role;
use App\Models\Contrat;
use App\Models\Facture;
use App\Models\Formule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
