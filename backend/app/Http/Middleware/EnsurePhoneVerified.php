<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Quand OTP_REQUIRED est actif, les opérations d'argent exigent un numéro vérifié. */
class EnsurePhoneVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('tontine.otp.required') && ! $request->user()?->phone_verified_at) {
            return response()->json(['message' => 'Vérifiez votre numéro de téléphone pour continuer.', 'code' => 'PHONE_NOT_VERIFIED'], 403);
        }

        return $next($request);
    }
}
