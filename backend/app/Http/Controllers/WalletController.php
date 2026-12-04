<?php

namespace App\Http\Controllers;

use App\Models\WalletTransaction;
use App\Services\DepositService;
use App\Services\FeexPayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        $transactions = WalletTransaction::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->through(fn (WalletTransaction $t) => [
                'id' => $t->id,
                'type' => $t->type,
                'amount' => $t->amount,
                'balance_after' => $t->balance_after,
                'description' => $t->description,
                'created_at' => $t->created_at->toIso8601String(),
            ]);

        return response()->json(['balance' => $user->balance, 'transactions' => $transactions]);
    }

    /** Moyens de recharge réellement disponibles (le premier est celui par défaut). */
    public function methods(DepositService $deposits): JsonResponse
    {
        return response()->json([
            'providers' => $deposits->availableProviders(),
            'networks' => collect(FeexPayService::NETWORKS)->map(fn ($label, $code) => ['code' => $code, 'label' => $label])->values(),
            'min' => config('tontine.deposit_min'),
            'max' => config('tontine.deposit_max'),
            'currency' => config('tontine.currency'),
        ]);
    }
}
