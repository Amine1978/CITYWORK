<?php

namespace App\Livewire\Auth;

use App\Actions\Fortify\PasswordValidationRules;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest')]
#[Title('Activer mon compte')]
class AcceptInvitation extends Component
{
    use PasswordValidationRules;

    #[Locked]
    public string $token = '';

    #[Locked]
    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $valid = true;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');

        $user = User::query()->where('email', $this->email)->first();
        $this->valid = $user !== null && Password::broker('invitations')->tokenExists($user, $token);
    }

    public function accept(): void
    {
        $this->validate(['password' => $this->passwordRules()], [], ['password' => 'mot de passe']);

        $status = Password::broker('invitations')->reset(
            ['email' => $this->email, 'token' => $this->token, 'password' => $this->password],
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();

                activity('utilisateurs')->performedOn($user)->causedBy($user)->log('Invitation acceptée');
                Auth::login($user);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            $this->valid = false;

            return;
        }

        session()->regenerate();
        session()->flash('toast', ['type' => 'success', 'title' => __('users.accept.done')]);

        $this->redirectRoute(Auth::user()->homeRoute());
    }

    public function render(): View
    {
        return view('livewire.auth.accept-invitation');
    }
}
