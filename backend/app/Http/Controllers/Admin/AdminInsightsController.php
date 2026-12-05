<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CycleContribution;
use App\Models\Deposit;
use App\Models\SavingsCard;
use App\Models\User;
use App\Models\Withdrawal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Statistiques par jour pour l'administrateur : lecture seule, aucune écriture ni mouvement d'argent.
 * Les jours sont ceux du fuseau de l'application (Africa/Abidjan) ; chaque jour de la période est présent, à zéro s'il n'y a rien.
 */
class AdminInsightsController extends Controller
{
    public const PERIODS = [7, 30, 90];

    /** Périodes « en cours » : aujourd'hui, la semaine (lundi → aujourd'hui), le mois (1er → aujourd'hui). */
    public const KINDS = ['day', 'week', 'month'];

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate([
            'days' => ['nullable', 'integer', 'in:'.implode(',', self::PERIODS)],
            'period' => ['nullable', 'in:'.implode(',', self::KINDS)],
        ]);
        $kind = $data['period'] ?? null;

        $tz = config('app.timezone');
        $to = CarbonImmutable::now($tz)->startOfDay();

        // Période courante et période de comparaison de durée égale (même nombre de jours écoulés)
        if ($kind === null) {
            $days = (int) ($data['days'] ?? 30);
            $from = $to->subDays($days - 1);
            $prevFrom = $from->subDays($days);
            $prevTo = $from->subDay();
        } else {
            $from = match ($kind) {
                'day' => $to,
                'week' => $to->startOfWeek(CarbonImmutable::MONDAY),
                'month' => $to->startOfMonth(),
            };
            $elapsed = (int) $from->diffInDays($to) + 1;
            $prevFrom = match ($kind) {
                'day' => $from->subDay(),
                'week' => $from->subWeek(),
                'month' => $from->subMonthNoOverflow(),
            };
            // Jamais au-delà de la fin de la période précédente (31 mars → 28 février)
            $prevTo = $prevFrom->addDays($elapsed - 1);
            $prevEnd = $kind === 'month' ? $prevFrom->endOfMonth()->startOfDay() : $from->subDay();
            if ($prevTo->greaterThan($prevEnd)) {
                $prevTo = $prevEnd;
            }
            $days = $elapsed;
        }

        // Série courante et période précédente (même durée) en une requête par source
        $series = [
            'deposits' => $this->perDay(Deposit::query()->where('status', Deposit::SUCCEEDED), 'credited_at', 'SUM(amount)', $prevFrom, $to),
            'deposit_counts' => $this->perDay(Deposit::query()->where('status', Deposit::SUCCEEDED), 'credited_at', 'COUNT(*)', $prevFrom, $to),
            'card_fees' => $this->perDay(SavingsCard::query()->where('status', SavingsCard::COMPLETED), 'completed_at', 'SUM(commission_amount)', $prevFrom, $to),
            'bubble_fees' => $this->perDay(CycleContribution::query()->whereIn('status', ['paid', 'paid_late']), 'paid_at', 'SUM(fee_amount)', $prevFrom, $to),
            'withdrawals' => $this->perDay(Withdrawal::query()->where('status', Withdrawal::PAID), 'paid_at', 'SUM(amount)', $prevFrom, $to),
            'new_users' => $this->perDay(User::query(), 'created_at', 'COUNT(*)', $prevFrom, $to),
        ];

        $rows = [];
        for ($d = $from; $d <= $to; $d = $d->addDay()) {
            $key = $d->toDateString();
            $card = (int) ($series['card_fees'][$key] ?? 0);
            $bubble = (int) ($series['bubble_fees'][$key] ?? 0);
            $rows[] = [
                'date' => $key,
                'deposits_amount' => (int) ($series['deposits'][$key] ?? 0),
                'deposits_count' => (int) ($series['deposit_counts'][$key] ?? 0),
                'card_fees' => $card,
                'bubble_fees' => $bubble,
                'fees_total' => $card + $bubble,
                'withdrawals_paid_amount' => (int) ($series['withdrawals'][$key] ?? 0),
                'new_users' => (int) ($series['new_users'][$key] ?? 0),
            ];
        }

        $previous = fn (string $name) => (int) collect($series[$name])->filter(fn ($v, $k) => $k >= $prevFrom->toDateString() && $k <= $prevTo->toDateString())->sum();

        return response()->json([
            'period' => $kind,
            'days' => $days,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'previous_from' => $prevFrom->toDateString(),
            'previous_to' => $prevTo->toDateString(),
            'rows' => $rows,
            'previous' => [
                'deposits_amount' => $previous('deposits'),
                'fees_total' => $previous('card_fees') + $previous('bubble_fees'),
                'withdrawals_paid_amount' => $previous('withdrawals'),
                'new_users' => $previous('new_users'),
            ],
        ]);
    }

    /**
     * @param  Builder<*>  $query
     * @return array<string, int> date (Y-m-d) → valeur
     */
    private function perDay(Builder $query, string $column, string $aggregate, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $tz = config('app.timezone');
        $day = "(\"{$column}\" AT TIME ZONE '{$tz}')::date";

        return $query
            ->where($column, '>=', $from)
            ->where($column, '<', $to->addDay())
            ->selectRaw("{$day} as day, {$aggregate} as value")
            ->groupByRaw($day)
            ->pluck('value', 'day')
            ->map(fn ($v) => (int) $v)
            ->all();
    }
}
