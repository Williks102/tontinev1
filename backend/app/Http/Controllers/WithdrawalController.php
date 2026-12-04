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
