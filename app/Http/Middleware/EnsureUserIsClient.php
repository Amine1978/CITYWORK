<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Portail réservé aux comptes clients.
 */
class EnsureUserIsClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isStaff()) {
            return redirect()->route('dashboard');
        }

        abort_unless($user?->isClient(), 403);

        return $next($request);
    }
}
