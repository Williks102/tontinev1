<?php

namespace App\Http\Controllers;

use App\Exceptions\CardException;
use App\Http\Requests\CreateCardRequest;
use App\Http\Requests\PayCardRequest;
use App\Http\Resources\CardResource;
use App\Models\SavingsCard;
use App\Services\CardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CardController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $cards = $this->progress(SavingsCard::query()->where('user_id', $request->user()->id))
            ->orderByRaw("CASE status WHEN 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->get();

        return CardResource::collection($cards);
    }

    public function show(Request $request, string $card): CardResource
    {
        return new CardResource($this->find($request, $card));
    }

    public function store(CreateCardRequest $request, CardService $cards): JsonResponse
    {
        try {
            $created = $cards->create($request->user(), $request->validated('title'), $request->validated('daily_amount'), $request->validated('total_days'));
        } catch (CardException $e) {
            return $this->fail($e);
        }

        return (new CardResource($this->find($request, $created->id)))->response()->setStatusCode(201);
    }

    public function pay(PayCardRequest $request, string $card, CardService $cards): JsonResponse|CardResource
    {
        try {
            $cards->pay($request->user(), $card, $request->validated('day_index'), $request->validated('count') ?? 1);
        } catch (CardException $e) {
            return $this->fail($e);
        }

        return $this->withBalance($request, $card);
    }

    public function withdraw(Request $request, string $card, CardService $cards): JsonResponse
    {
        try {
            $result = $cards->withdraw($request->user(), $card);
        } catch (CardException $e) {
            return $this->fail($e);
        }

        return response()->json([
            'card' => new CardResource($this->find($request, $card)),
            'commission' => $result['commission'],
            'payout' => $result['payout'],
            'balance' => $request->user()->fresh()->balance,
        ]);
    }

    private function withBalance(Request $request, string $card): JsonResponse
    {
        return response()->json([
            'card' => new CardResource($this->find($request, $card)),
            'balance' => $request->user()->fresh()->balance,
        ]);
    }

    private function find(Request $request, string $id): SavingsCard
    {
        // Une carte d'un autre utilisateur est introuvable
        return $this->progress(SavingsCard::query()->where('user_id', $request->user()->id))
            ->with(['payments' => fn ($q) => $q->select('id', 'card_id', 'day_index')])
            ->findOrFail($id);
    }

    private function progress($query)
    {
        return $query->withCount(['payments as paid_count'])->withSum(['payments as paid_total'], 'amount');
    }

    private function fail(CardException $e): JsonResponse
    {
        return response()->json(array_filter(['message' => $e->getMessage(), 'code' => $e->errorCode]), $e->status);
    }
}
