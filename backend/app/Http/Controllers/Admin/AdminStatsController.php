<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Bubble;
use App\Models\CycleContribution;
use App\Models\Deposit;
use App\Models\SavingsCard;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Http\JsonResponse;

class AdminStatsController extends Controller
{
    public function show(): JsonResponse
    {
        // Commissions encaissées : bulles (à chaque cotisation payée) et cartes (retenue au retrait, cartes terminées seulement)
        $bubbleFees = (int) CycleContribution::query()->whereIn('status', ['paid', 'paid_late'])->sum('fee_amount');
        $cardFees = (int) SavingsCard::query()->where('status', SavingsCard::COMPLETED)->sum('commission_amount');

        return response()->json([
            'users' => User::query()->count(),
            'wallet_total' => (int) User::query()->sum('balance'),
            'active_cards' => SavingsCard::query()->where('status', 'active')->count(),
            'active_bubbles' => Bubble::query()->where('status', 'active')->count(),
            'open_bubbles' => Bubble::query()->whereIn('status', ['filling', 'ready'])->count(),
            'pending_withdrawals' => Withdrawal::query()->where('status', 'pending')->count(),
            'approved_withdrawals' => Withdrawal::query()->where('status', 'approved')->count(),
            'withdrawals_in_progress_amount' => (int) Withdrawal::query()->whereIn('status', ['pending', 'approved'])->sum('amount'),
            // Recharges : seules celles confirmées par webhook (crédit effectif) comptent dans les montants
            'deposits_today_amount' => (int) Deposit::query()->where('status', Deposit::SUCCEEDED)->where('credited_at', '>=', now()->startOfDay())->sum('amount'),
            'deposits_total_amount' => (int) Deposit::query()->where('status', Deposit::SUCCEEDED)->sum('amount'),
            'deposits_pending' => Deposit::query()->where('status', Deposit::PENDING)->count(),
            'deposits_review' => Deposit::query()->where('status', Deposit::REVIEW)->count(),
            'new_users_7d' => User::query()->where('created_at', '>=', now()->subDays(7))->count(),
            'bubble_fees_collected' => $bubbleFees,
            'card_fees_collected' => $cardFees,
            'fees_collected_total' => $bubbleFees + $cardFees,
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
