<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Un compte suspendu perd l'accès immédiatement (pas seulement à la prochaine connexion). */
class EnsureNotBanned
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->is_banned) {
            $user->tokens()->delete();

            return response()->json(['message' => 'Votre compte est suspendu. Contactez le support.'], 403);
        }

        return $next($request);
    }
}
