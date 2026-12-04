<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CardResource;
use App\Models\SavingsCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Suivi des cartes d'épargne, en lecture seule. Cotiser et retirer restent l'affaire du propriétaire
 * (CardService) : l'administrateur ne déplace jamais l'argent d'une carte.
 */
class AdminCardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $cards = $this->progress(SavingsCard::query()->with('user:id,full_name'))
            ->when(in_array($status, [SavingsCard::ACTIVE, SavingsCard::COMPLETED], true), fn ($query) => $query->where('status', $status))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('title', 'ilike', $like)
                ->orWhereHas('user', fn ($u) => $u->where('full_name', 'ilike', $like))))
            ->orderByDesc('created_at')
            ->limit(100)->get();

        return response()->json([
            'data' => $cards->map(fn (SavingsCard $c) => $this->row($c, $request)),
            // Totaux de la plateforme, indépendants du filtre
            'counts' => [
                'active' => SavingsCard::query()->where('status', SavingsCard::ACTIVE)->count(),
                'completed' => SavingsCard::query()->where('status', SavingsCard::COMPLETED)->count(),
            ],
        ]);
    }

    public function show(Request $request, string $card): JsonResponse
    {
        $model = $this->progress(SavingsCard::query()->with(['user:id,full_name', 'payments']))->findOrFail($card);

        return response()->json($this->row($model, $request));
    }

    private function progress($query)
    {
        return $query->withCount(['payments as paid_count'])->withSum(['payments as paid_total'], 'amount');
    }

    /** Pas de téléphone ni de solde : le nom suffit à reconnaître le propriétaire. */
    private function row(SavingsCard $c, Request $request): array
    {
        return array_merge((new CardResource($c))->toArray($request), [
            'user' => ['id' => $c->user?->id, 'full_name' => $c->user?->full_name],
        ]);
    }
}
