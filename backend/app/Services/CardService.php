<?php

namespace App\Services;

use App\Exceptions\CardException;
use App\Exceptions\InsufficientFundsException;
use App\Models\CardPayment;
use App\Models\SavingsCard;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Épargne individuelle (SPEC.md §2).
 *
 *  - Les cases se cochent dans l'ordre strict, une cotisation = un débit du portefeuille.
 *  - Au retrait, la plateforme retient UNE cotisation (daily_amount) et verse le reste.
 *  - Le retrait clôture la carte et ne peut se faire qu'une fois.
 *
 * Verrous toujours pris dans le même ordre (carte, puis utilisateur) pour éviter les interblocages.
 */
class CardService
{
    public function __construct(private WalletService $wallet) {}

    public function create(User $user, string $title, int $dailyAmount, int $totalDays): SavingsCard
    {
        return DB::transaction(function () use ($user, $title, $dailyAmount, $totalDays) {
            // Verrou sur l'utilisateur : deux créations simultanées ne dépassent pas la limite
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $active = SavingsCard::query()->where('user_id', $user->id)->where('status', SavingsCard::ACTIVE)->count();
            if ($active >= config('tontine.card.max_active')) {
                throw new CardException('Vous avez atteint le nombre maximum de cartes actives ('.config('tontine.card.max_active').').');
            }

            $card = new SavingsCard;
            $card->forceFill([
                'user_id' => $user->id,
                'title' => $title,
                'daily_amount' => $dailyAmount,
                'total_days' => $totalDays,
                'status' => SavingsCard::ACTIVE,
            ])->save();

            return $card;
        });
    }

    /**
     * Coche la case $dayIndex, qui doit être la prochaine. Le client envoie l'indice qu'il croit être le suivant :
     * un double appui ou une requête rejouée ne coche ni ne débite deux fois.
     */
    public function pay(User $user, string $cardId, int $dayIndex, int $count = 1): SavingsCard
    {
        return DB::transaction(function () use ($user, $cardId, $dayIndex, $count) {
            $card = $this->lockOwnedCard($user, $cardId);

            if ($card->status !== SavingsCard::ACTIVE) {
                throw new CardException('Cette carte est clôturée.');
            }

            $paid = CardPayment::query()->where('card_id', $card->id)->count();
            if ($paid >= $card->total_days) {
                throw new CardException('Toutes les cases de cette carte sont déjà cotisées. Vous pouvez effectuer le retrait.');
            }
            if ($dayIndex !== $paid) {
                throw new CardException('Cette case ne peut pas être cotisée maintenant. Prochaine case : '.($paid + 1).'.', 409, 'WRONG_BOX');
            }
            if ($count < 1 || $paid + $count > $card->total_days) {
                throw new CardException('Il ne reste que '.($card->total_days - $paid).' case(s) à cotiser sur cette carte.');
            }

            // Rattrapage : plusieurs cases d'un coup, en un seul paiement, tout ou rien
            $first = $dayIndex + 1;
            $last = $dayIndex + $count;
            try {
                $this->wallet->debit(
                    $user->id,
                    $card->daily_amount * $count,
                    'card_payment',
                    $count === 1
                        ? "Cotisation carte « {$card->title} » — jour {$first}"
                        : "Cotisation carte « {$card->title} » — jours {$first} à {$last}",
                    "card:{$card->id}:day:{$dayIndex}:count:{$count}",
                    ['card_id' => $card->id, 'day_index' => $dayIndex, 'count' => $count],
                );
            } catch (InsufficientFundsException $e) {
                throw new CardException($e->getMessage(), 422, 'INSUFFICIENT_BALANCE');
            }

            for ($i = 0; $i < $count; $i++) {
                $payment = new CardPayment;
                $payment->forceFill(['card_id' => $card->id, 'day_index' => $dayIndex + $i, 'amount' => $card->daily_amount])->save();
            }

            return $card;
        });
    }

    /** @return array{card: SavingsCard, commission: int, payout: int} */
    public function withdraw(User $user, string $cardId): array
    {
        return DB::transaction(function () use ($user, $cardId) {
            $card = $this->lockOwnedCard($user, $cardId);

            if ($card->status !== SavingsCard::ACTIVE) {
                throw new CardException('Cette carte a déjà été clôturée.');
            }

            $paidCount = CardPayment::query()->where('card_id', $card->id)->count();
            $total = (int) CardPayment::query()->where('card_id', $card->id)->sum('amount');

            if ($paidCount === 0) {
                throw new CardException("Aucune cotisation à retirer pour l'instant.");
            }
            if ($paidCount < $card->total_days && ! config('tontine.card.early_withdrawal')) {
                throw new CardException('Le retrait sera possible quand toutes les cases seront cotisées ('.$paidCount.'/'.$card->total_days.').');
            }

            // La plateforme retient une cotisation ; jamais plus que ce qui a été versé
            $commission = min($card->daily_amount, $total);
            $payout = $total - $commission;

            if ($payout > 0) {
                $this->wallet->credit(
                    $user->id,
                    $payout,
                    'card_withdrawal',
                    "Retrait carte « {$card->title} »",
                    "card:{$card->id}:payout",
                    ['card_id' => $card->id, 'total' => $total, 'commission' => $commission],
                );
            }

            $card->forceFill([
                'status' => SavingsCard::COMPLETED,
                'commission_amount' => $commission,
                'payout_amount' => $payout,
                'completed_at' => now(),
            ])->save();

            return ['card' => $card, 'commission' => $commission, 'payout' => $payout];
        });
    }

    private function lockOwnedCard(User $user, string $cardId): SavingsCard
    {
        // Une carte d'un autre utilisateur est introuvable (jamais « interdite » : on ne révèle pas son existence)
        return SavingsCard::query()->where('user_id', $user->id)->whereKey($cardId)->lockForUpdate()->firstOrFail();
    }
}
