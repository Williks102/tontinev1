<?php

namespace App\Http\Controllers;

use App\Models\Bubble;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Vitrine des bulles pour l'accueil des membres : les nouveautés et celles qui se remplissent vite.
 * Lecture seule. Ne montre que des bulles ouvertes (en remplissage) et jamais le nom ni le téléphone d'un membre ;
 * rejoindre passe par POST /bubbles/{bubble}/join (mêmes contrôles sous verrou).
 */
class BubbleDiscoverController extends Controller
{
    /** Une bulle est une « nouveauté » pendant 14 jours ; « ça cartonne » = positions prises sur les 7 derniers jours. */
    public const NEW_DAYS = 14;

    public const TRENDING_DAYS = 7;

    public const LIMIT = 6;

    public function __invoke(Request $request): JsonResponse
    {
        $me = $request->user()->id;

        $openQuery = fn () => Bubble::query()
            ->where('status', Bubble::FILLING)
            ->withCount([
                'slots as filled_positions',
                'slots as my_positions' => fn ($q) => $q->where('user_id', $me),
                'slots as recent_joins' => fn ($q) => $q->where('created_at', '>=', now()->subDays(self::TRENDING_DAYS)),
            ]);

        $teaser = fn (Bubble $b) => [
            'id' => $b->id,
            'name' => $b->name,
            'pot_amount' => $b->pot_amount,
            'per_position_amount' => $b->perPositionAmount(),
            'period_unit' => $b->period_unit,
            'period_value' => $b->period_value,
            'max_positions' => $b->max_positions,
            'filled_positions' => $b->filled_positions,
            'free_positions' => max(0, $b->max_positions - $b->filled_positions),
            'my_positions' => $b->my_positions,
            'can_join' => $b->my_positions < $b->max_positions_per_member && $b->filled_positions < $b->max_positions,
            'recent_joins' => $b->recent_joins,
            'created_at' => $b->created_at->toIso8601String(),
        ];

        // Les bulles ouvertes sont peu nombreuses : on classe en PHP (PostgreSQL n'accepte pas un alias de comptage dans HAVING / ORDER BY expression)
        $all = $openQuery()->orderByDesc('created_at')->limit(200)->get();

        $new = $all->filter(fn (Bubble $b) => $b->created_at->greaterThanOrEqualTo(now()->subDays(self::NEW_DAYS)))->take(self::LIMIT);

        $trending = $all->filter(fn (Bubble $b) => $b->recent_joins > 0)
            ->sortByDesc(fn (Bubble $b) => [$b->recent_joins, $b->filled_positions / $b->max_positions])
            ->take(self::LIMIT);

        // Les autres bulles ouvertes : on peut toujours rejoindre une bulle ouverte, même ancienne et calme (les plus remplies d'abord)
        $shown = $new->pluck('id')->merge($trending->pluck('id'));
        $open = $all->reject(fn (Bubble $b) => $shown->contains($b->id))
            ->sortByDesc(fn (Bubble $b) => $b->filled_positions / $b->max_positions)
            ->take(self::LIMIT);

        return response()->json([
            'open' => $open->map($teaser)->values(),
            'new' => $new->map($teaser)->values(),
            'trending' => $trending->map($teaser)->values(),
        ]);
    }
}
