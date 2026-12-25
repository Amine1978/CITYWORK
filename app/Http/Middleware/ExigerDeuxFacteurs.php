<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Double authentification obligatoire (administrateur, comptable) :
 * - à la première requête où elle est exigée, le délai d'activation démarre ;
 * - une fois le délai passé sans activation, seule la page Profil (activation) reste
 *   accessible, avec la déconnexion et les routes d'activation de Fortify ;
 * - la désactivation est refusée à ces comptes.
 */
class ExigerDeuxFacteurs
{
    /** Routes toujours permises à un compte bloqué. */
    private const PERMISES = [
        'profile', 'logout',
        'two-factor.enable', 'two-factor.confirm', 'two-factor.qr-code', 'two-factor.secret-key',
        'two-factor.recovery-codes', 'two-factor.regenerate-recovery-codes',
        'password.confirm', 'password.confirmation',
        'verification.notice', 'verification.verify', 'verification.send',
    ];

    /** Composants Livewire utilisables par un compte bloqué. */
    private const COMPOSANTS = ['profile.profile-page'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || ! $user->deuxFacteursObligatoire()) {
            return $next($request);
        }

        if ($request->routeIs('two-factor.disable')) {
            abort(403, __('securite.deux_facteurs.desactivation_refusee'));
        }

        if ($user->two_factor_confirmed_at !== null) {
            return $next($request);
        }

        if ($user->deux_facteurs_exige_le === null) {
            $user->forceFill(['deux_facteurs_exige_le' => now()])->saveQuietly();
        }

        if (! $user->deuxFacteursBloque() || $request->routeIs(...self::PERMISES)) {
            return $next($request);
        }

        if ($request->is('livewire/update')) {
            return $this->composantsPermis($request) ? $next($request) : abort(403, __('securite.deux_facteurs.bloque'));
        }

        if ($request->expectsJson()) {
            abort(403, __('securite.deux_facteurs.bloque'));
        }

        return redirect()->route('profile');
    }

    private function composantsPermis(Request $request): bool
    {
        $composants = $request->input('components');
        if (! is_array($composants) || $composants === []) {
            return false;
        }
        foreach ($composants as $c) {
            $snapshot = json_decode(is_array($c) ? (string) ($c['snapshot'] ?? '') : '', true);
            if (! in_array($snapshot['memo']['name'] ?? null, self::COMPOSANTS, true)) {
                return false;
            }
        }

        return true;
    }
}
