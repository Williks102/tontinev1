<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\WithdrawalException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewWithdrawalRequest;
use App\Http\Resources\WithdrawalResource;
use App\Models\Withdrawal;
use App\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminWithdrawalController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $status = $request->query('status');

        return WithdrawalResource::collection(
            Withdrawal::query()->with('user:id,full_name')
                ->when(is_string($status) && $status !== '', fn ($q) => $q->where('status', $status))
                ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")
                ->orderBy('created_at')
                ->limit(100)->get()
        );
    }

    public function approve(Request $request, string $withdrawal, WithdrawalService $withdrawals): JsonResponse
    {
        return $this->run(fn () => $withdrawals->approve($request->user(), $withdrawal));
    }

    public function paid(ReviewWithdrawalRequest $request, string $withdrawal, WithdrawalService $withdrawals): JsonResponse
    {
        $ref = $request->validated('payout_reference');
        if (! $ref) {
            return response()->json(['message' => 'Saisissez la référence du transfert.', 'errors' => ['payout_reference' => ['Requis.']]], 422);
        }

        return $this->run(fn () => $withdrawals->markPaid($request->user(), $withdrawal, $ref));
    }

    public function reject(ReviewWithdrawalRequest $request, string $withdrawal, WithdrawalService $withdrawals): JsonResponse
    {
        $reason = $request->validated('reason');
        if (! $reason) {
            return response()->json(['message' => 'Indiquez le motif du refus.', 'errors' => ['reason' => ['Requis.']]], 422);
        }

        return $this->run(fn () => $withdrawals->reject($request->user(), $withdrawal, $reason));
    }

    private function run(callable $action): JsonResponse
    {
        try {
            $w = $action();
        } catch (WithdrawalException $e) {
            return response()->json(array_filter(['message' => $e->getMessage(), 'code' => $e->errorCode]), $e->status);
        }

        return response()->json(new WithdrawalResource($w->load('user:id,full_name')));
    }
}
