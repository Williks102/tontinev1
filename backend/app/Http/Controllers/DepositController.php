<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentGatewayException;
use App\Http\Requests\CreateDepositRequest;
use App\Http\Resources\DepositResource;
use App\Models\Deposit;
use App\Services\DepositService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepositController extends Controller
{
    public function store(CreateDepositRequest $request, DepositService $deposits): JsonResponse
    {
        $data = $request->validated();

        try {
            $deposit = $deposits->create($request->user(), $data['provider'], $data['amount'], $data['network'] ?? null, $data['phone'] ?? null);
        } catch (PaymentGatewayException) {
            return response()->json(['message' => "Le paiement n'a pas pu être lancé. Réessayez dans un instant."], 502);
        }

        return (new DepositResource($deposit))->response()->setStatusCode(201);
    }

    /**
     * Suivi d'une recharge. Tant qu'elle est en attente, on relit son état chez le prestataire : l'utilisateur
     * voit son solde à jour même si le webhook a du retard.
     */
    public function show(Request $request, string $deposit, DepositService $deposits): DepositResource
    {
        // Un utilisateur ne voit que ses propres recharges
        $record = Deposit::query()->where('user_id', $request->user()->id)->findOrFail($deposit);

        if ($record->status === Deposit::PENDING) {
            $deposits->reconcile($record);
            $record = $record->fresh();
        }

        return new DepositResource($record);
    }
}
