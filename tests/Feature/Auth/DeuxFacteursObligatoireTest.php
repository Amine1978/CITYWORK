<?php

use App\Enums\Role;
use App\Livewire\Profile\ProfilePage;
use App\Livewire\Users\UserIndex;
use App\Models\User;
use App\Support\Navigation;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;

function avecDeuxFacteurs(User $user): User
{
    $user->forceFill([
        'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $user;
}

function obligatoire(User $user): User
{
    $user->forceFill(['deux_facteurs_obligatoire' => true])->save();

    return $user;
}

it('reste facultative tant que la case n’est pas cochée', function () {
    $admin = userWithRole(Role::Admin);
    $admin->forceFill(['deux_facteurs_exige_le' => now()->subDays(30)])->save();

    $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertDontSee('La double authentification est obligatoire');
    expect($admin->fresh()->deuxFacteursBloque())->toBeFalse();
    Livewire::actingAs(avecDeuxFacteurs($admin))->test(ProfilePage::class)->assertSee('Désactiver');
});

it('se coche dans la fiche de l’utilisateur, pour un administrateur ou un comptable seulement', function () {
    $admin = userWithRole(Role::Admin);
    $compta = userWithRole(Role::Comptable);
    $accueil = userWithRole(Role::Accueil);

    Livewire::actingAs($admin)->test(UserIndex::class)
        ->call('edit', $compta->id)->assertSet('form.deux_facteurs_obligatoire', false)
        ->set('form.deux_facteurs_obligatoire', true)->call('save')->assertHasNoErrors()
        ->call('edit', $accueil->id)->set('form.deux_facteurs_obligatoire', true)->call('save');

    expect($compta->fresh()->deux_facteurs_obligatoire)->toBeTrue()->and($compta->fresh()->deuxFacteursObligatoire())->toBeTrue()
        ->and($accueil->fresh()->deux_facteurs_obligatoire)->toBeFalse()
        ->and(Activity::query()->where('log_name', 'securite')->where('subject_id', $compta->id)->value('description'))->toBe('Double authentification rendue obligatoire');
});

it('laisse 7 jours avec un bandeau, puis réserve la page Profil au compte non activé', function () {
    $admin = obligatoire(userWithRole(Role::Admin));

    $this->actingAs($admin)->get(route('dashboard'))->assertOk()
        ->assertSee('La double authentification est obligatoire pour votre compte');
    expect($admin->fresh()->deux_facteurs_exige_le)->not->toBeNull()
        ->and($admin->fresh()->deuxFacteursEcheance()->toDateString())->toBe(now()->addDays(7)->toDateString());

    $this->travel(8)->days();
    $admin->refresh();
    $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('profile'));
    $this->get(route('factures.index'))->assertRedirect(route('profile'));
    $this->get(route('profile'))->assertOk()->assertSee('Activez la double authentification pour continuer');
    expect(Navigation::for($admin))->toBe([]);

    // Activation depuis le profil : l'accès revient.
    $c = Livewire::actingAs($admin)->test(ProfilePage::class)
        ->call('requireTwoFactorAction', 'enable')->set('confirmPassword', 'password')->call('confirmUserPassword');
    $c->set('code', (new Google2FA)->getCurrentOtp(decrypt($admin->fresh()->two_factor_secret)))->call('confirmTwoFactor')->assertHasNoErrors();
    $this->actingAs($admin->fresh())->get(route('dashboard'))->assertOk()->assertDontSee('La double authentification est obligatoire');
});

it('laisse passer le composant du profil et bloque les autres pour un compte bloqué', function () {
    $compta = obligatoire(userWithRole(Role::Comptable));
    $compta->forceFill(['deux_facteurs_exige_le' => now()->subDays(10)])->save();
    $snapshot = fn (string $nom) => json_encode(['data' => [], 'memo' => ['name' => $nom, 'id' => 'x'], 'checksum' => 'x']);

    $this->actingAs($compta)->postJson('/livewire/update', ['components' => [['snapshot' => $snapshot('factures.facture-index'), 'updates' => [], 'calls' => []]]])
        ->assertForbidden();
    // Le profil passe le contrôle (Livewire refuse ensuite ce faux instantané, mais pas avec un 403).
    expect($this->postJson('/livewire/update', ['components' => [['snapshot' => $snapshot('profile.profile-page'), 'updates' => [], 'calls' => []]]])->status())->not->toBe(403);
});

it('n’exige rien de l’accueil ni des clients du portail', function () {
    $accueil = userWithRole(Role::Accueil);
    $accueil->forceFill(['deux_facteurs_obligatoire' => true, 'deux_facteurs_exige_le' => now()->subDays(30)])->save();
    $this->actingAs($accueil)->get(route('dashboard'))->assertOk()->assertDontSee('La double authentification est obligatoire');
    expect($accueil->deuxFacteursBloque())->toBeFalse();
});

it('refuse la désactivation quand elle est obligatoire', function () {
    $admin = avecDeuxFacteurs(obligatoire(userWithRole(Role::Admin)));

    Livewire::actingAs($admin)->test(ProfilePage::class)
        ->assertDontSee('Désactiver')
        ->call('requireTwoFactorAction', 'disable')->set('confirmPassword', 'password')->call('confirmUserPassword')
        ->assertDispatched('toast', type: 'error');
    expect($admin->fresh()->two_factor_confirmed_at)->not->toBeNull();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->deleteJson(route('two-factor.disable'))->assertForbidden();
    expect($admin->fresh()->two_factor_secret)->not->toBeNull();
});

it('permet à l’administrateur de réinitialiser la double authentification d’un autre compte', function () {
    $admin = avecDeuxFacteurs(userWithRole(Role::Admin));
    $compta = avecDeuxFacteurs(obligatoire(userWithRole(Role::Comptable)));

    Livewire::actingAs($admin)->test(UserIndex::class)
        ->assertSee('Double authentification : Activée')
        ->call('confirmerReinitialisation', $compta->id)->assertSet('showReinitialiser', true)
        ->set('motDePasseAdmin', 'mauvais')->call('reinitialiserDeuxFacteurs')->assertHasErrors('motDePasseAdmin')
        ->set('motDePasseAdmin', 'password')->call('reinitialiserDeuxFacteurs')->assertHasNoErrors()
        ->assertSet('showReinitialiser', false);

    $compta->refresh();
    expect($compta->two_factor_secret)->toBeNull()->and($compta->two_factor_confirmed_at)->toBeNull()
        ->and($compta->deuxFacteursBloque())->toBeTrue()
        ->and(Activity::query()->where('log_name', 'securite')->where('subject_id', $compta->id)->exists())->toBeTrue();

    // Ni sur son propre compte, ni par un autre rôle.
    Livewire::actingAs($admin)->test(UserIndex::class)->call('confirmerReinitialisation', $admin->id)->assertForbidden();
    Livewire::actingAs(avecDeuxFacteurs(userWithRole(Role::Comptable)))->test(UserIndex::class)->assertForbidden();
});
