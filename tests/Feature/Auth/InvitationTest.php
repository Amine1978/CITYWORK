<?php

use App\Actions\Users\InviteUser;
use App\Enums\Role;
use App\Livewire\Auth\AcceptInvitation;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Livewire\Livewire;

it('invite un utilisateur et lui permet de choisir son mot de passe', function () {
    Notification::fake();
    $admin = userWithRole(Role::Admin);

    $user = app(InviteUser::class)->handle('Salma Accueil', 'Salma@Example.com', Role::Accueil, $admin);

    expect($user->email)->toBe('salma@example.com')
        ->and($user->hasRole('accueil'))->toBeTrue()
        ->and($user->email_verified_at)->toBeNull();

    $token = null;
    Notification::assertSentTo($user, InvitationNotification::class, function ($n) use (&$token) {
        $token = $n->token;

        return true;
    });

    $this->get(route('invitation.accept', ['token' => $token, 'email' => $user->email]))->assertOk()->assertSee('Activer mon compte');

    Livewire::withQueryParams(['email' => $user->email])
        ->test(AcceptInvitation::class, ['token' => $token])
        ->assertSet('valid', true)
        ->set('password', 'nouveau2026pass')
        ->set('password_confirmation', 'nouveau2026pass')
        ->call('accept')
        ->assertRedirect(route('dashboard'));

    $user->refresh();
    expect($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('nouveau2026pass', $user->password))->toBeTrue();
    $this->assertAuthenticatedAs($user);
});

it('refuse un lien d’invitation invalide ou expiré', function () {
    Notification::fake();
    $user = app(InviteUser::class)->handle('Mehdi', 'mehdi@example.com', Role::Comptable);

    Livewire::withQueryParams(['email' => $user->email])
        ->test(AcceptInvitation::class, ['token' => 'faux-jeton'])
        ->assertSet('valid', false)
        ->assertSee('invalide ou a expiré');

    $token = null;
    Notification::assertSentTo($user, InvitationNotification::class, function ($n) use (&$token) {
        $token = $n->token;

        return true;
    });

    $this->travel(8)->days();

    Livewire::withQueryParams(['email' => $user->email])
        ->test(AcceptInvitation::class, ['token' => $token])
        ->assertSet('valid', false);
});

it('impose un mot de passe robuste', function () {
    Notification::fake();
    $user = app(InviteUser::class)->handle('Mehdi', 'mehdi@example.com', Role::Comptable);
    $token = Password::broker('invitations')->createToken($user);

    Livewire::withQueryParams(['email' => $user->email])
        ->test(AcceptInvitation::class, ['token' => $token])
        ->set('password', 'court')
        ->set('password_confirmation', 'court')
        ->call('accept')
        ->assertHasErrors('password');

    expect(User::find($user->id)->email_verified_at)->toBeNull();
});
