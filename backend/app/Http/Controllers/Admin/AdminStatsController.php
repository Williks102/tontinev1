<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Bubble;
use App\Models\CycleContribution;
use App\Models\SavingsCard;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Http\JsonResponse;

class AdminStatsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'users' => User::query()->count(),
            'wallet_total' => (int) User::query()->sum('balance'),
            'active_cards' => SavingsCard::query()->where('status', 'active')->count(),
            'active_bubbles' => Bubble::query()->where('status', 'active')->count(),
            'open_bubbles' => Bubble::query()->whereIn('status', ['filling', 'ready'])->count(),
            'pending_withdrawals' => Withdrawal::query()->where('status', 'pending')->count(),
            'approved_withdrawals' => Withdrawal::query()->where('status', 'approved')->count(),
            'withdrawals_in_progress_amount' => (int) Withdrawal::query()->whereIn('status', ['pending', 'approved'])->sum('amount'),
            // Commissions des bulles encaissées (les cartes retiennent la leur au retrait)
            'bubble_fees_collected' => (int) CycleContribution::query()->whereIn('status', ['paid', 'paid_late'])->sum('fee_amount'),
        ]);
    }

    public function audit(): JsonResponse
    {
        $logs = AuditLog::query()->orderByDesc('created_at')->limit(100)->get();
        $names = User::query()->whereIn('id', $logs->pluck('admin_id'))->pluck('full_name', 'id');

        return response()->json($logs->map(fn ($l) => [
            'id' => $l->id, 'admin' => $names[$l->admin_id] ?? null, 'action' => $l->action,
            'subject_type' => $l->subject_type, 'subject_id' => $l->subject_id, 'meta' => $l->meta,
            'created_at' => $l->created_at->toIso8601String(),
        ]));
    }
}
