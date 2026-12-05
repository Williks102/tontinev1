<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Deposit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Suivi des recharges, en lecture seule : le statut ne change que par DepositService (webhook signé). */
class AdminDepositController extends Controller
{
    private const PER_PAGE = 30;

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $page = max(1, (int) $request->query('page', 1));

        $deposits = Deposit::query()->with('user:id,full_name')
            ->when(is_string($status) && in_array($status, [Deposit::PENDING, Deposit::SUCCEEDED, Deposit::FAILED, Deposit::REVIEW], true), fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE status WHEN 'review' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE + 1)->get();

        return response()->json(['has_more' => $deposits->count() > self::PER_PAGE, 'data' => $deposits->take(self::PER_PAGE)->map(fn (Deposit $d) => [
            'id' => $d->id,
            'user' => ['full_name' => $d->user?->full_name],
            'provider' => $d->provider,
            'network' => $d->network,
            'amount' => $d->amount,
            'status' => $d->status,
            'failure_reason' => $d->failure_reason,
            'created_at' => $d->created_at->toIso8601String(),
            'credited_at' => $d->credited_at?->toIso8601String(),
        ])->values()]);
    }
}
