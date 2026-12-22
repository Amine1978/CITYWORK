<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Réinitialisation (ou première définition après invitation) du mot de passe.
     * Le lien reçu par e-mail prouve la possession de l'adresse : elle est marquée vérifiée.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, ['password' => $this->passwordRules()])->validate();

        $user->forceFill([
            'password' => $input['password'],
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        activity('securite')->performedOn($user)->causedBy($user)->log('Mot de passe défini par lien e-mail');
    }
}
