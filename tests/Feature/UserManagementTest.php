<?php

use App\Enums\Role;
use App\Livewire\Users\UserIndex;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    $this->admin = userWithRole(Role::Admin, ['name' => 'Admin Principal']);
    $this->actingAs($this->admin);
});

it('liste, recherche et filtre les utilisateurs', function () {
    userWithRole(Role::Accueil, ['name' => 'Salma Accueil']);
    userWithRole(Role::Comptable, ['name' => 'Mehdi Compta']);

    Livewire::test(UserIndex::class)
        ->assertSee('Salma Accueil')->assertSee('Mehdi Compta')
        ->set('search', 'salma')
        ->assertSee('Salma Accueil')->assertDontSee('Mehdi Compta')
        ->set('search', '')
        ->set('role', 'comptable')
        ->assertSee('Mehdi Compta')->assertDontSee('Salma Accueil');
});

it('ignore une colonne de tri inconnue', function () {
    Livewire::withQueryParams(['tri' => 'password; drop table users', 'sens' => 'n_importe'])
        ->test(UserIndex::class)
        ->assertOk();
});

it('invite un utilisateur depuis le tiroir', function () {
    Livewire::test(UserIndex::class)
        ->call('create')
        ->assertSet('showDrawer', true)
        ->set('form.name', 'Nouvelle Comptable')
        ->set('form.email', 'compta2@example.com')
        ->set('form.role', 'comptable')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showDrawer', false);

    $user = User::query()->where('email', 'compta2@example.com')->sole();
    expect($user->hasRole('comptable'))->toBeTrue();
    Notification::assertSentTo($user, InvitationNotification::class);
});

it('refuse le rôle client et les e-mails déjà utilisés', function () {
    $existing = userWithRole(Role::Accueil);

    Livewire::test(UserIndex::class)
        ->call('create')
        ->set('form.name', 'X')
        ->set('form.email', $existing->email)
        ->set('form.role', 'client')
        ->call('save')
        ->assertHasErrors(['form.email' => 'unique', 'form.role' => 'in']);
});

it('modifie le rôle d’un utilisateur et le trace', function () {
    $user = userWithRole(Role::Accueil);

    Livewire::test(UserIndex::class)
        ->call('edit', $user->id)
        ->set('form.role', 'comptable')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->hasRole('comptable'))->toBeTrue();
    $this->assertDatabaseHas('activity_log', ['description' => 'Rôle modifié', 'subject_id' => $user->id]);
});

it('garde au moins un administrateur actif', function () {
    Livewire::test(UserIndex::class)
        ->call('edit', $this->admin->id)
        ->set('form.role', 'accueil')
        ->call('save')
        ->assertHasErrors('form.role');

    expect($this->admin->fresh()->hasRole('admin'))->toBeTrue();
});

it('interdit de se désactiver soi-même', function () {
    Livewire::test(UserIndex::class)
        ->call('confirmToggle', $this->admin->id)
        ->call('toggleActive')
        ->assertDispatched('toast');

    expect($this->admin->fresh()->is_active)->toBeTrue();
});

it('désactive puis réactive un compte', function () {
    $user = userWithRole(Role::Comptable);

    Livewire::test(UserIndex::class)->call('confirmToggle', $user->id)->call('toggleActive');
    expect($user->fresh()->is_active)->toBeFalse();

    Livewire::test(UserIndex::class)->call('confirmToggle', $user->id)->call('toggleActive');
    expect($user->fresh()->is_active)->toBeTrue();
});

it('interdit la gestion des utilisateurs hors administrateur', function () {
    $this->actingAs(userWithRole(Role::Comptable));

    Livewire::test(UserIndex::class)->assertForbidden();
});
