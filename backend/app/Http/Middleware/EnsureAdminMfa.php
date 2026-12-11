<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Quand ADMIN_MFA_REQUIRED est actif, un administrateur sans double authentification n'accède à rien d'autre qu'à son inscription. */
class EnsureAdminMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('tontine.admin_mfa_required') && $request->user()?->totp_enabled_at === null) {
            return response()->json([
                'message' => 'Activez la double authentification de votre compte administrateur pour continuer.',
                'mfa_setup_required' => true,
            ], 403);
        }

        return $next($request);
    }
}
