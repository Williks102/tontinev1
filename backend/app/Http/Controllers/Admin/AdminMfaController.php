<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminMfa;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminMfaController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        return response()->json([
            'enabled' => $request->user()->totp_enabled_at !== null,
            'required' => (bool) config('tontine.admin_mfa_required'),
        ]);
    }

    /** Génère (ou régénère, tant qu'elle n'est pas confirmée) la clé à saisir dans l'application d'authentification. */
    public function setup(Request $request, AdminMfa $mfa): JsonResponse
    {
        $user = $request->user();
        if ($user->totp_enabled_at !== null) {
            return response()->json(['message' => 'La double authentification est déjà active.'], 409);
        }

        $secret = $mfa->newSecret();
        $user->forceFill(['totp_secret' => $secret, 'totp_last_step' => null])->save();

        return response()->json(['secret' => $secret, 'otpauth_uri' => $mfa->otpauthUri($user, $secret)]);
    }

    public function enable(Request $request, AdminMfa $mfa): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:6']]);
        $user = $request->user();

        if ($user->totp_enabled_at !== null) {
            return response()->json(['message' => 'La double authentification est déjà active.'], 409);
        }
        if ($user->totp_secret === null || ! $mfa->verify($user, $data['code'])) {
            return response()->json(['message' => 'Code incorrect. Vérifiez l\'heure de votre téléphone et réessayez.'], 422);
        }

        $user->forceFill(['totp_enabled_at' => now()])->save();
        AuditLogger::log($user, 'mfa.enable', 'user', $user->id);

        return response()->json(['enabled' => true]);
    }

    /** Désactivation : mot de passe ET code actuel, pour qu'un téléphone resté ouvert ne suffise pas. */
    public function disable(Request $request, AdminMfa $mfa): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:72'], 'code' => ['required', 'string', 'size:6']]);
        $user = $request->user();

        if ($user->totp_enabled_at === null) {
            return response()->json(['message' => 'La double authentification n\'est pas active.'], 409);
        }
        if (config('tontine.admin_mfa_required')) {
            return response()->json(['message' => 'La double authentification est obligatoire pour les administrateurs.'], 403);
        }
        if (! Hash::check($data['password'], $user->password_hash) || ! $mfa->verify($user, $data['code'])) {
            return response()->json(['message' => 'Mot de passe ou code incorrect.'], 422);
        }

        $user->forceFill(['totp_secret' => null, 'totp_enabled_at' => null, 'totp_last_step' => null])->save();
        AuditLogger::log($user, 'mfa.disable', 'user', $user->id);

        return response()->json(['enabled' => false]);
    }
}
