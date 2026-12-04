<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BubbleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateBubbleRequest;
use App\Http\Requests\StartBubbleRequest;
use App\Models\Bubble;
use App\Services\AuditLogger;
use App\Services\BubbleService;
use App\Services\CycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AdminBubbleController extends Controller
{
    public function index(): JsonResponse
    {
        $bubbles = Bubble::query()->withCount('slots')->orderByDesc('created_at')->get();

        return response()->json($bubbles->map(fn ($b) => $this->summary($b, $b->slots_count)));
    }

    public function store(CreateBubbleRequest $request, BubbleService $bubbles): JsonResponse
    {
        try {
            $v = $request->validated();
            $bubble = $bubbles->create($request->user(), $v['name'], $v['pot_amount'], $v['max_positions'], $v['period_unit'], $v['period_value'], $v['max_positions_per_member'] ?? null);
        } catch (BubbleException $e) {
            return $this->fail($e);
        }

        AuditLogger::log($request->user(), 'bubble.create', 'bubble', $bubble->id, ['pot_amount' => $bubble->pot_amount, 'positions' => $bubble->max_positions]);

        return response()->json($this->summary($bubble, 0), 201);
    }

    public function start(StartBubbleRequest $request, string $bubble, BubbleService $bubbles): JsonResponse
    {
        try {
            $start = $request->validated('start_date');
            $started = $bubbles->start($bubble, $start ? Carbon::parse($start) : null);
        } catch (BubbleException $e) {
            return $this->fail($e);
        }

        AuditLogger::log($request->user(), 'bubble.start', 'bubble', $started->id);

        return response()->json($this->summary($started, $started->max_positions));
    }

    public function cancel(Request $request, string $bubble, BubbleService $bubbles): JsonResponse
    {
        try {
            $cancelled = $bubbles->cancel($bubble);
        } catch (BubbleException $e) {
            return $this->fail($e);
        }

        AuditLogger::log($request->user(), 'bubble.cancel', 'bubble', $cancelled->id);

        return response()->json($this->summary($cancelled, null));
    }

    public function closeCycle(Request $request, string $bubble, int $cycle, CycleService $cycles): JsonResponse
    {
        try {
            $closed = $cycles->close($bubble, $cycle);
        } catch (BubbleException $e) {
            return $this->fail($e);
        }

        AuditLogger::log($request->user(), 'bubble.close_cycle', 'bubble', $bubble, ['cycle' => $cycle, 'closed' => $closed]);

        return response()->json(['closed' => $closed]);
    }

    private function summary(Bubble $b, ?int $filled): array
    {
        return [
            'id' => $b->id, 'name' => $b->name, 'status' => $b->status, 'pot_amount' => $b->pot_amount,
            'max_positions' => $b->max_positions, 'filled_positions' => $filled,
            'contribution_amount' => $b->contribution_amount, 'fee_amount' => $b->fee_amount,
            'period_unit' => $b->period_unit, 'period_value' => $b->period_value,
            'start_date' => $b->start_date?->toIso8601String(), 'current_cycle' => $b->current_cycle,
        ];
    }

    private function fail(BubbleException $e): JsonResponse
    {
        return response()->json(array_filter(['message' => $e->getMessage(), 'code' => $e->errorCode]), $e->status);
    }
}
