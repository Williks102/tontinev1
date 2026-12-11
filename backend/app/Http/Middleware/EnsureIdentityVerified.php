<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Quand IDENTITY_REQUIRED_FOR_WITHDRAWAL est actif, un retrait de plus de IDENTITY_WITHDRAWAL_THRESHOLD FCFA (50 000 par défaut)
 * exige une identité vérifiée. En dessous, le mot de passe ressaisi suffit.
 */
class EnsureIdentityVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        // Montant lu tel qu'envoyé : s'il est invalide, la validation du contrôleur le refusera ; il ne peut jamais contourner le seuil
        $amount = (int) $request->input('amount');
        $threshold = (int) config('tontine.identity.withdrawal_threshold');

        if (config('tontine.identity.required_for_withdrawal') && $amount > $threshold && $request->user()?->identity_status !== 'verified') {
            return response()->json([
                'message' => 'Au-dessus de '.number_format($threshold, 0, ',', ' ').' FCFA, faites vérifier votre identité pour retirer de l\'argent.',
                'code' => 'IDENTITY_NOT_VERIFIED',
            ], 403);
        }

        return $next($request);
    }
}
