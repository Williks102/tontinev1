<?php

namespace App\Http\Controllers;

use App\Exceptions\WithdrawalException;
use App\Http\Requests\CreateWithdrawalRequest;
use App\Http\Resources\WithdrawalResource;
use App\Models\Withdrawal;
use App\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class WithdrawalController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return WithdrawalResource::collection(
            Withdrawal::query()->where('user_id', $request->user()->id)->orderByDesc('created_at')->limit(50)->get()
        );
    }

    public function store(CreateWithdrawalRequest $request, WithdrawalService $withdrawals): JsonResponse
    {
        // Mot de passe ressaisi : trop d'erreurs bloquent les essais un moment (jeton volé, téléphone prêté)
        $key = 'withdraw-password:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => 'Trop d\'erreurs de mot de passe. Réessayez dans quelques minutes.'], 429);
        }
        if (! Hash::check($request->validated('password'), $request->user()->password_hash)) {
            RateLimiter::hit($key, 15 * 60);

            return response()->json(['message' => 'Mot de passe incorrect.', 'errors' => ['password' => ['Mot de passe incorrect.']]], 422);
        }
        RateLimiter::clear($key);

        try {
            $w = $withdrawals->request($request->user(), $request->validated('amount'), $request->validated('network'), $request->validated('phone'));
        } catch (WithdrawalException $e) {
            return $this->fail($e);
        }

        return response()->json(['withdrawal' => new WithdrawalResource($w), 'balance' => $request->user()->fresh()->balance], 201);
    }

    public function cancel(Request $request, string $withdrawal, WithdrawalService $withdrawals): JsonResponse
    {
        try {
            $w = $withdrawals->cancel($request->user(), $withdrawal);
        } catch (WithdrawalException $e) {
            return $this->fail($e);
        }

        return response()->json(['withdrawal' => new WithdrawalResource($w), 'balance' => $request->user()->fresh()->balance]);
    }

    private function fail(WithdrawalException $e): JsonResponse
    {
        return response()->json(array_filter(['message' => $e->getMessage(), 'code' => $e->errorCode]), $e->status);
    }
}
