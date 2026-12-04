<?php

namespace App\Console\Commands;

use App\Models\CycleContribution;
use App\Models\SavingsCard;
use App\Services\PushNotifier;
use Illuminate\Console\Command;

class SendReminders extends Command
{
    protected $signature = 'reminders:send';

    protected $description = 'Rappels push : cotisation de bulle à payer dans les 24 h, jours de carte manqués (une fois par jour)';

    public function handle(PushNotifier $push): int
    {
        $sent = 0;

        // Bulle : tour ouvert, échéance dans les 24 h, cotisation pas encore payée
        CycleContribution::query()->where('status', 'due')
            ->whereHas('cycle', fn ($q) => $q->where('status', 'pending')->where('opens_at', '<=', now())->whereBetween('due_at', [now(), now()->addDay()]))
            ->with('cycle.bubble')->chunkById(200, function ($rows) use ($push, &$sent) {
                foreach ($rows as $c) {
                    $push->dispatchTo($c->user_id, 'Cotisation à payer', 'Votre cotisation de '.number_format($c->total(), 0, ',', ' ')." FCFA pour la bulle « {$c->cycle->bubble->name} » est à payer d'ici demain.", ['bubble_id' => $c->cycle->bubble_id]);
                    $sent++;
                }
            });

        // Carte : au moins 2 jours de retard (même règle que l'application)
        SavingsCard::query()->where('status', 'active')->withCount('payments as paid_count')->chunkById(200, function ($cards) use ($push, &$sent) {
            foreach ($cards as $card) {
                $due = min($card->total_days, (int) $card->created_at->copy()->startOfDay()->diffInDays(now()->startOfDay()) + 1);
                $behind = max(0, $due - $card->paid_count);
                if ($behind >= 2) {
                    $push->dispatchTo($card->user_id, 'Carte en retard', "Il vous manque {$behind} jours sur « {$card->title} ». Rattrapez-les en un seul paiement.", ['card_id' => $card->id]);
                    $sent++;
                }
            }
        });

        $this->info("{$sent} rappel(s) envoyé(s).");

        return self::SUCCESS;
    }
}
