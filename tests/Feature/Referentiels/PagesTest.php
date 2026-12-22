<?php

use App\Enums\Role;
use App\Livewire\CommandPalette;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Livewire\Livewire;

it('affiche chaque page des référentiels avec les données de démonstration', function (string $route) {
    $this->seed(DemoSeeder::class);
    $admin = User::query()->where('email', 'admin@citywork.tn')->sole();

    $params = $route === 'clients.show' ? [Client::query()->firstOrFail()] : [];
    $this->actingAs($admin)->get(route($route, $params))->assertOk();
})->with(['clients.index', 'clients.show', 'contrats.index', 'formules.index', 'bureaux.index', 'courrier.index']);

it('applique la matrice des rôles aux référentiels', function (Role $role, string $route, int $status) {
    $this->actingAs(userWithRole($role))->get(route($route))->assertStatus($status);
})->with([
    'accueil – clients' => [Role::Accueil, 'clients.index', 200],
    'accueil – bureaux' => [Role::Accueil, 'bureaux.index', 200],
    'accueil – courrier' => [Role::Accueil, 'courrier.index', 200],
    'accueil – formules' => [Role::Accueil, 'formules.index', 403],
    'accueil – contrats' => [Role::Accueil, 'contrats.index', 403],
    'comptable – formules' => [Role::Comptable, 'formules.index', 200],
    'comptable – contrats' => [Role::Comptable, 'contrats.index', 200],
    'comptable – bureaux' => [Role::Comptable, 'bureaux.index', 200],
    'comptable – courrier' => [Role::Comptable, 'courrier.index', 200],
]);

it('trouve un client dans la palette de commandes', function () {
    $client = Client::factory()->create(['raison_sociale' => 'Olivea Export']);

    Livewire::actingAs(userWithRole(Role::Accueil))
        ->test(CommandPalette::class)
        ->set('query', 'olivea')
        ->assertSee('Olivea Export')
        ->assertSee(route('clients.show', $client), false);
});
