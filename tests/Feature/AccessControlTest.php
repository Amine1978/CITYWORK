<?php

use App\Enums\Role;
use App\Models\User;

it('redirige les invités vers la connexion', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with(['dashboard', 'centre.edit', 'users.index', 'profile', 'portal.home']);

it('applique la matrice des rôles au back-office', function (Role $role, string $route, int $status) {
    $this->actingAs(userWithRole($role))->get(route($route))->assertStatus($status);
})->with([
    'admin – tableau de bord' => [Role::Admin, 'dashboard', 200],
    'admin – fiche du centre' => [Role::Admin, 'centre.edit', 200],
    'admin – utilisateurs' => [Role::Admin, 'users.index', 200],
    'accueil – tableau de bord' => [Role::Accueil, 'dashboard', 200],
    'accueil – fiche du centre' => [Role::Accueil, 'centre.edit', 403],
    'accueil – utilisateurs' => [Role::Accueil, 'users.index', 403],
    'comptable – tableau de bord' => [Role::Comptable, 'dashboard', 200],
    'comptable – fiche du centre' => [Role::Comptable, 'centre.edit', 403],
    'comptable – utilisateurs' => [Role::Comptable, 'users.index', 403],
]);

it('cantonne un client à son portail', function () {
    $client = userWithRole(Role::Client);

    $this->actingAs($client)->get(route('dashboard'))->assertRedirect(route('portal.home'));
    $this->actingAs($client)->get(route('centre.edit'))->assertRedirect(route('portal.home'));
    $this->actingAs($client)->get(route('portal.home'))->assertOk();
});

it('renvoie le personnel du portail vers le back-office', function () {
    $this->actingAs(userWithRole(Role::Comptable))->get(route('portal.home'))->assertRedirect(route('dashboard'));
});

it('refuse un compte sans rôle', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertForbidden();
});

it('n’affiche dans le menu que les pages autorisées', function () {
    $this->actingAs(userWithRole(Role::Accueil))->get(route('dashboard'))
        ->assertSee('Tableau de bord')
        ->assertDontSee(route('parametres'))
        ->assertDontSee('Utilisateurs');

    $this->actingAs(userWithRole(Role::Admin))->get(route('dashboard'))
        ->assertSee(route('parametres'))
        ->assertDontSee(route('charte.edit')) // regroupée dans Paramètres
        ->assertSee('Utilisateurs');
});

it('accorde à chaque rôle les permissions prévues', function () {
    $accueil = userWithRole(Role::Accueil);
    $comptable = userWithRole(Role::Comptable);
    $admin = userWithRole(Role::Admin);

    expect($accueil->can('courrier.gerer'))->toBeTrue()
        ->and($accueil->can('bureaux.gerer'))->toBeTrue()
        ->and($accueil->can('factures.voir'))->toBeFalse()
        ->and($accueil->can('parametres.gerer'))->toBeFalse()
        ->and($comptable->can('reglements.gerer'))->toBeTrue()
        ->and($comptable->can('rapprochement.gerer'))->toBeTrue()
        ->and($comptable->can('factures.gerer'))->toBeFalse()
        ->and($comptable->can('parametres.gerer'))->toBeFalse()
        ->and($admin->can('parametres.gerer'))->toBeTrue()
        ->and($admin->can('portail.acces'))->toBeFalse();
});
