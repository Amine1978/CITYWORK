<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;

it('affiche la page de connexion en français', function () {
    $this->get('/login')->assertOk()->assertSee('Bon retour parmi nous')->assertSee('Mot de passe oublié ?');
});

it('connecte le personnel et le dirige vers le tableau de bord', function () {
    $user = userWithRole(Role::Comptable);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull();
    $this->assertDatabaseHas('activity_log', ['log_name' => 'securite', 'description' => 'Connexion', 'causer_id' => $user->id]);
});

it('dirige un client vers son portail', function () {
    $user = userWithRole(Role::Client);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('portal.home'));
});

it('refuse un mauvais mot de passe et trace l’échec', function () {
    $user = userWithRole(Role::Admin);

    $this->post('/login', ['email' => $user->email, 'password' => 'mauvais'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    $this->assertDatabaseHas('activity_log', ['description' => 'Échec de connexion']);
});

it('refuse la connexion d’un compte désactivé', function () {
    $user = userWithRole(Role::Admin, ['is_active' => false]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.inactive')]);

    $this->assertGuest();
});

it('déconnecte un utilisateur désactivé pendant sa session', function () {
    $user = userWithRole(Role::Accueil);
    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->update(['is_active' => false]);

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('n’offre pas d’inscription libre', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret12345', 'password_confirmation' => 'secret12345'])
        ->assertNotFound();
    expect(User::query()->count())->toBe(0);
});

it('exige une adresse e-mail vérifiée', function () {
    $user = userWithRole(Role::Admin, ['email_verified_at' => null]);

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('verification.notice'));
});

it('envoie un lien de réinitialisation du mot de passe', function () {
    Notification::fake();
    $user = userWithRole(Role::Admin);

    $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');

    Notification::assertSentTo($user, ResetPassword::class);
});
