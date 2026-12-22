<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back-office réservé au personnel ; un client est renvoyé vers son portail.
 */
class EnsureUserIsStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isClient()) {
            return redirect()->route('portal.home');
        }

        abort_unless($user?->isStaff(), 403);

        return $next($request);
    }
}
