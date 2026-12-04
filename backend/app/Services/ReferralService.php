<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Parrainage. Le barème est défini par l'administrateur (SettingsService) ; à 0 le parrainage n'octroie rien.
 *
 * Le bonus n'est versé qu'APRÈS la première vraie recharge Mobile Money du filleul (≥ minimum), jamais à l'inscription :
 * créer des faux comptes ne rapporte rien tant qu'aucun argent réel n'est entré. Le versement est idempotent (statut
 * vérifié sous verrou, référence unique par bonus) et n'a lieu qu'une fois par filleul.
 *
 * Attention : le bonus est un crédit financé par la plateforme (il n'est pas adossé à un paiement du filleul).
 * Il est donc plafonné par parrain et désactivé tant que l'administrateur n'a pas fixé de montant.
 */
class ReferralService
{
    public function __construct(private WalletService $wallet, private SettingsService $settings, private PushNotifier $push) {}

    public function link(User $referee, ?User $referrer): void
    {
        if (! $referrer || $referrer->id === $referee->id) {
            return;
        }

        $r = new Referral;
        $r->forceFill(['referrer_id' => $referrer->id, 'referee_id' => $referee->id, 'status' => Referral::PENDING])->save();
    }

    /** À appeler dans la transaction de crédit d'une recharge validée. */
    public function onDeposit(string $userId, int $amount): void
    {
        $referral = Referral::query()->where('referee_id', $userId)->where('status', Referral::PENDING)->lockForUpdate()->first();
        if (! $referral) {
            return;
        }
        if ($amount < $this->settings->get('referral.min_first_deposit')) {
            return; // trop petite : reste en attente d'une recharge suffisante
        }

        $referrerBonus = $this->settings->get('referral.referrer_bonus');
        $refereeBonus = $this->settings->get('referral.referee_bonus');
        $cap = $this->settings->get('referral.max_rewards_per_referrer');
        $referrer = User::query()->find($referral->referrer_id);

        $rewarded = Referral::query()->where('referrer_id', $referral->referrer_id)->where('status', Referral::REWARDED)->count();
        $eligible = ($referrerBonus > 0 || $refereeBonus > 0)
            && $referrer && ! $referrer->is_banned
            && ($cap === 0 || $rewarded < $cap);

        if (! $eligible) {
            // Parrainage non récompensé (désactivé, plafond atteint, parrain suspendu) : on le clôt pour ne pas rouvrir la porte plus tard
            $referral->forceFill(['status' => Referral::SKIPPED])->save();

            return;
        }

        if ($referrerBonus > 0) {
            $this->wallet->credit($referral->referrer_id, $referrerBonus, 'referral_bonus', 'Bonus de parrainage', "referral:{$referral->id}:referrer", ['referral_id' => $referral->id]);
            $this->push->dispatchTo($referral->referrer_id, 'Bonus de parrainage', number_format($referrerBonus, 0, ',', ' ').' FCFA ajoutés : votre filleul a fait sa première recharge.', ['referral_id' => $referral->id]);
        }
        if ($refereeBonus > 0) {
            $this->wallet->credit($referral->referee_id, $refereeBonus, 'referral_bonus', 'Bonus de bienvenue (parrainage)', "referral:{$referral->id}:referee", ['referral_id' => $referral->id]);
        }

        $referral->forceFill(['status' => Referral::REWARDED, 'referrer_bonus' => $referrerBonus, 'referee_bonus' => $refereeBonus, 'rewarded_at' => now()])->save();
    }

    /** Vue du parrain : son code, les règles en vigueur, ses filleuls (prénom seulement, jamais de numéro). */
    public function overview(User $user): array
    {
        $rows = Referral::query()->where('referrer_id', $user->id)->with('referee:id,full_name')->orderByDesc('created_at')->get();

        return [
            'code' => $user->referral_code,
            'rules' => [
                'referrer_bonus' => $this->settings->get('referral.referrer_bonus'),
                'referee_bonus' => $this->settings->get('referral.referee_bonus'),
                'min_first_deposit' => $this->settings->get('referral.min_first_deposit'),
            ],
            'total_referred' => $rows->count(),
            'total_rewarded' => $rows->where('status', Referral::REWARDED)->count(),
            'total_earned' => (int) $rows->where('status', Referral::REWARDED)->sum('referrer_bonus'),
            'referrals' => $rows->map(fn ($r) => [
                'name' => explode(' ', trim($r->referee->full_name))[0],
                'status' => $r->status,
                'bonus' => $r->status === Referral::REWARDED ? $r->referrer_bonus : 0,
                'created_at' => $r->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
