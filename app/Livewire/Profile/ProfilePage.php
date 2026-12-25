<?php

namespace App\Livewire\Profile;

use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Mon profil')]
class ProfilePage extends Component
{
    public string $name = '';

    public string $email = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    // Double authentification
    public bool $showPasswordModal = false;

    public string $confirmPassword = '';

    public string $pendingAction = '';

    public string $code = '';

    public bool $showRecoveryCodes = false;

    public function mount(): void
    {
        $user = $this->user();
        $this->name = $user->name;
        $this->email = $user->email;
    }

    #[Computed]
    public function user(): User
    {
        return auth()->user();
    }

    public function updateProfile(UpdateUserProfileInformation $action): void
    {
        $this->resetErrorBag();
        $emailChanged = mb_strtolower(trim($this->email)) !== $this->user()->email;

        $action->update($this->user(), ['name' => $this->name, 'email' => $this->email]);

        $this->dispatch('toast', type: 'success', title: __('profile.saved'),
            message: $emailChanged ? __('profile.email_changed') : '');
    }

    public function updatePassword(UpdateUserPassword $action): void
    {
        $this->resetErrorBag();

        $action->update($this->user(), [
            'current_password' => $this->current_password,
            'password' => $this->password,
            'password_confirmation' => $this->password_confirmation,
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->dispatch('toast', type: 'success', title: __('profile.password_saved'));
    }

    /* ---------- Double authentification ---------- */

    public function offersTwoFactor(): bool
    {
        return (bool) $this->user()->primaryRole()?->offersTwoFactor();
    }

    /**
     * Les actions de sécurité demandent une confirmation récente du mot de passe.
     */
    public function requireTwoFactorAction(string $action): void
    {
        abort_unless($this->offersTwoFactor(), 403);
        abort_unless(in_array($action, ['enable', 'disable', 'regenerate', 'show'], true), 400);

        if ($this->passwordRecentlyConfirmed()) {
            $this->runTwoFactorAction($action);

            return;
        }

        $this->pendingAction = $action;
        $this->confirmPassword = '';
        $this->resetErrorBag('confirmPassword');
        $this->showPasswordModal = true;
    }

    public function confirmUserPassword(): void
    {
        $this->resetErrorBag('confirmPassword');

        if (! Hash::check($this->confirmPassword, $this->user()->password)) {
            $this->addError('confirmPassword', __('auth.password'));

            return;
        }

        session()->put('auth.password_confirmed_at', time());
        $this->showPasswordModal = false;
        $this->confirmPassword = '';
        $this->runTwoFactorAction($this->pendingAction);
    }

    private function passwordRecentlyConfirmed(): bool
    {
        return time() - (int) session('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800);
    }

    private function runTwoFactorAction(string $action): void
    {
        $user = $this->user();

        // Obligatoire pour ce rôle : on peut annuler une activation en cours, pas la désactiver.
        if ($action === 'disable' && $user->two_factor_confirmed_at !== null && $user->deuxFacteursObligatoire()) {
            $this->dispatch('toast', type: 'error', title: __('securite.deux_facteurs.desactivation_refusee'));

            return;
        }

        match ($action) {
            'enable' => app(EnableTwoFactorAuthentication::class)($user),
            'disable' => app(DisableTwoFactorAuthentication::class)($user),
            'regenerate' => app(GenerateNewRecoveryCodes::class)($user),
            default => null,
        };

        if (in_array($action, ['regenerate', 'show'], true)) {
            $this->showRecoveryCodes = true;
        }

        if ($action === 'disable') {
            $this->showRecoveryCodes = false;
            activity('securite')->performedOn($user)->causedBy($user)->log('Double authentification désactivée');
            $this->dispatch('toast', type: 'warning', title: __('profile.two_factor.disabled'));
        }

        unset($this->user);
    }

    public function confirmTwoFactor(ConfirmTwoFactorAuthentication $confirm): void
    {
        abort_unless($this->offersTwoFactor(), 403);
        $this->resetErrorBag('code');

        try {
            $confirm($this->user(), preg_replace('/\s+/', '', $this->code));
        } catch (ValidationException) {
            $this->addError('code', __('profile.two_factor.invalid_code'));

            return;
        }

        $this->code = '';
        $this->showRecoveryCodes = true;
        unset($this->user);
        activity('securite')->performedOn($this->user())->causedBy($this->user())->log('Double authentification activée');
        $this->dispatch('toast', type: 'success', title: __('profile.two_factor.enabled'));
    }

    public function render(): View
    {
        $layout = $this->user()->isClient() ? 'components.layouts.portal' : 'components.layouts.app';

        return view('livewire.profile.profile-page')->layout($layout);
    }
}
