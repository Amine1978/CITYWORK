<?php

use App\Enums\Role;
use App\Livewire\Profile\ProfilePage;
use Illuminate\Auth\Notifications\VerifyEmail;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

it('met à jour le nom du profil', function () {
    $user = userWithRole(Role::Accueil);

    Livewire::actingAs($user)->test(ProfilePage::class)
        ->set('name', 'Salma B.')
        ->call('updateProfile')
        ->assertHasNoErrors();

    expect($user->fresh()->name)->toBe('Salma B.');
});

it('demande une nouvelle vérification quand l’e-mail change', function () {
    Notification::fake();
    $user = userWithRole(Role::Accueil);

    Livewire::actingAs($user)->test(ProfilePage::class)
        ->set('email', 'nouvelle@example.com')
        ->call('updateProfile');

    expect($user->fresh()->email_verified_at)->toBeNull();
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('change le mot de passe après vérification de l’actuel', function () {
    $user = userWithRole(Role::Comptable);

    Livewire::actingAs($user)->test(ProfilePage::class)
        ->set('current_password', 'faux')
        ->set('password', 'nouveau2026pass')
        ->set('password_confirmation', 'nouveau2026pass')
        ->call('updatePassword')
        ->assertHasErrors('current_password');

    Livewire::actingAs($user)->test(ProfilePage::class)
        ->set('current_password', 'password')
        ->set('password', 'nouveau2026pass')
        ->set('password_confirmation', 'nouveau2026pass')
        ->call('updatePassword')
        ->assertHasNoErrors();

    expect(Hash::check('nouveau2026pass', $user->fresh()->password))->toBeTrue();
});

it('active la double authentification d’un administrateur après confirmation du mot de passe', function () {
    $user = userWithRole(Role::Admin);

    $component = Livewire::actingAs($user)->test(ProfilePage::class)
        ->call('requireTwoFactorAction', 'enable')
        ->assertSet('showPasswordModal', true)
        ->set('confirmPassword', 'mauvais')
        ->call('confirmUserPassword')
        ->assertHasErrors('confirmPassword')
        ->set('confirmPassword', 'password')
        ->call('confirmUserPassword')
        ->assertSet('showPasswordModal', false);

    $user->refresh();
    expect($user->two_factor_secret)->not->toBeNull()
        ->and($user->two_factor_confirmed_at)->toBeNull();

    $code = (new Google2FA)->getCurrentOtp(decrypt($user->two_factor_secret));
    $component->set('code', $code)->call('confirmTwoFactor')->assertHasNoErrors();

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();
});

it('demande le code à la connexion quand la double authentification est active', function () {
    $user = userWithRole(Role::Comptable);
    $user->forceFill([
        'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
});

it('ne propose pas la double authentification à l’accueil', function () {
    Livewire::actingAs(userWithRole(Role::Accueil))->test(ProfilePage::class)
        ->assertDontSee('Activer la double authentification')
        ->call('requireTwoFactorAction', 'enable')
        ->assertForbidden();
});
