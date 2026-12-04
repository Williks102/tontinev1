<?php

namespace App\Http\Controllers;

use App\Exceptions\BubbleException;
use App\Http\Requests\JoinBubbleRequest;
use App\Http\Resources\BubbleResource;
use App\Models\Bubble;
use App\Services\BubbleService;
use App\Services\CycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BubbleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $userId = $request->user()->id;

        // Bulles ouvertes à tous + celles dont je fais partie
        $bubbles = Bubble::query()
            ->where(fn ($q) => $q->whereIn('status', [Bubble::FILLING, Bubble::READY])
                ->orWhereHas('slots', fn ($s) => $s->where('user_id', $userId)))
            ->where('status', '!=', Bubble::CANCELLED)
            ->with('slots.user')
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'filling' THEN 1 WHEN 'ready' THEN 2 ELSE 3 END")
            ->orderByDesc('created_at')
            ->get();

        return BubbleResource::collection($bubbles);
    }

    public function show(Request $request, string $bubble, CycleService $cycles): BubbleResource
    {
        $cycles->closeDue($bubble); // clôture paresseuse : ne dépend pas que du planificateur

        return new BubbleResource($this->find($request, $bubble));
    }

    public function join(JoinBubbleRequest $request, string $bubble, BubbleService $bubbles): JsonResponse|BubbleResource
    {
        $this->find($request, $bubble); // 404 si la bulle n'est pas visible

        try {
            $bubbles->join($request->user(), $bubble, $request->validated('positions') ?? 1);
        } catch (BubbleException $e) {
            return $this->fail($e);
        }

        return new BubbleResource($this->find($request, $bubble));
    }

    public function leave(Request $request, string $bubble, BubbleService $bubbles): JsonResponse|BubbleResource
    {
        $this->find($request, $bubble);

        try {
            $bubbles->leave($request->user(), $bubble);
        } catch (BubbleException $e) {
            return $this->fail($e);
        }

        return new BubbleResource($this->find($request, $bubble));
    }

    public function payCycle(Request $request, string $bubble, int $cycle, CycleService $cycles): JsonResponse
    {
        $this->find($request, $bubble);

        try {
            $cycles->closeDue($bubble);
            $cycles->pay($request->user(), $bubble, $cycle);
        } catch (BubbleException $e) {
            return $this->fail($e);
        }

        return response()->json([
            'bubble' => new BubbleResource($this->find($request, $bubble)),
            'balance' => $request->user()->fresh()->balance,
        ]);
    }

    private function find(Request $request, string $id): Bubble
    {
        $userId = $request->user()->id;

        return Bubble::query()
            ->where(fn ($q) => $q->whereIn('status', [Bubble::FILLING, Bubble::READY])
                ->orWhereHas('slots', fn ($s) => $s->where('user_id', $userId)))
            ->with(['slots.user', 'cycles.beneficiary', 'cycles.contributions'])
            ->findOrFail($id);
    }

    private function fail(BubbleException $e): JsonResponse
    {
        return response()->json(array_filter(['message' => $e->getMessage(), 'code' => $e->errorCode]), $e->status);
    }
}
