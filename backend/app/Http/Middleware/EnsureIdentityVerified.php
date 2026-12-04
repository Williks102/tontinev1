<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Quand IDENTITY_REQUIRED_FOR_WITHDRAWAL est actif, un retrait exige une identité vérifiée. */
class EnsureIdentityVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('tontine.identity.required_for_withdrawal') && $request->user()?->identity_status !== 'verified') {
            return response()->json(['message' => 'Faites vérifier votre identité pour retirer de l\'argent.', 'code' => 'IDENTITY_NOT_VERIFIED'], 403);
        }

        return $next($request);
    }
}
