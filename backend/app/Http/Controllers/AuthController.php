<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /** Hash factice pour qu'un numéro inconnu coûte le même temps qu'un mot de passe erroné. */
    private const DUMMY_HASH = '$2y$12$TE7DsuAd8fYGnd9vK28mIueqACa.Dq6ZkxDXXqlt4X96/bghr33Q6';

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $referrer = isset($data['referral_code'])
                ? User::query()->where('referral_code', $data['referral_code'])->first()
                : null;

            $user = new User;
            $user->fill([
                'full_name' => trim($data['full_name']),
                'phone' => $data['phone'],
                'email' => $data['email'] ?? null,
                'password_hash' => $data['password'], // haché par le cast « hashed » du modèle
                'referral_code' => $this->newReferralCode(),
                'referred_by' => $referrer?->id,
            ]);
            $user->save();
            app(\App\Services\ReferralService::class)->link($user, $referrer);

            return $user;
        });

        return response()->json([
            'user' => new UserResource($user->fresh()),
            'token' => $user->createToken('mobile')->plainTextToken,
        ], 201);
    }

    public function login(LoginRequest $request, \App\Services\AdminMfa $mfa): JsonResponse
    {
        $user = User::query()->where('phone', $request->validated('phone'))->first();

        $passwordOk = Hash::check($request->validated('password'), $user?->password_hash ?? self::DUMMY_HASH);

        // Même message pour un numéro inconnu et un mot de passe erroné : on ne révèle pas quels numéros ont un compte
        if (! $user || ! $passwordOk) {
            return response()->json(['message' => 'Numéro ou mot de passe incorrect.'], 401);
        }

        if ($user->is_banned) {
            return response()->json(['message' => 'Votre compte est suspendu. Contactez le support.'], 403);
        }

        // Administrateur inscrit à la double authentification : le mot de passe ne suffit pas
        if ($user->isAdmin() && $user->totp_enabled_at !== null) {
            $code = (string) $request->input('otp_code', '');
            if ($code === '') {
                return response()->json(['message' => 'Entrez le code de votre application d\'authentification.', 'mfa_required' => true], 422);
            }
            if (! $mfa->verify($user, $code)) {
                return response()->json(['message' => 'Code incorrect ou déjà utilisé.', 'mfa_required' => true], 401);
            }
        }

        return response()->json([
            'user' => new UserResource($user),
            'token' => $user->createToken('mobile')->plainTextToken,
        ]);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }

    /** Code court sans caractères ambigus (ni 0/O, ni 1/I), unique. */
    private function newReferralCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (User::query()->where('referral_code', $code)->exists());

        return $code;
    }
}
