<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Deposit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Suivi des recharges, en lecture seule : le statut ne change que par DepositService (webhook signé). */
class AdminDepositController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status');

        $deposits = Deposit::query()->with('user:id,full_name')
            ->when(is_string($status) && in_array($status, [Deposit::PENDING, Deposit::SUCCEEDED, Deposit::FAILED, Deposit::REVIEW], true), fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE status WHEN 'review' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->limit(100)->get();

        return response()->json(['data' => $deposits->map(fn (Deposit $d) => [
            'id' => $d->id,
            'user' => ['full_name' => $d->user?->full_name],
            'provider' => $d->provider,
            'network' => $d->network,
            'amount' => $d->amount,
            'status' => $d->status,
            'failure_reason' => $d->failure_reason,
            'created_at' => $d->created_at->toIso8601String(),
            'credited_at' => $d->credited_at?->toIso8601String(),
        ])]);
    }
}
