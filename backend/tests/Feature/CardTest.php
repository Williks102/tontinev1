<?php

namespace Tests\Feature;

use App\Models\CardPayment;
use App\Models\SavingsCard;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    private function fund(int $amount, ?User $user = null): void
    {
        app(WalletService::class)->credit(($user ?? $this->user)->id, $amount, 'deposit', 'Recharge test');
    }

    private function balance(?User $user = null): int
    {
        return ($user ?? $this->user)->fresh()->balance;
    }

    private function createCard(array $overrides = [], ?User $user = null): string
    {
        return $this->actingAs($user ?? $this->user)->postJson('/api/cards', $overrides + [
            'title' => 'Ma tontine', 'daily_amount' => 2_000, 'total_days' => 5,
        ])->assertCreated()->json('id');
    }

    private function pay(string $cardId, int $dayIndex, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->user)->postJson("/api/cards/{$cardId}/pay", ['day_index' => $dayIndex]);
    }

    private function payAll(string $cardId, int $days): void
    {
        for ($i = 0; $i < $days; $i++) {
            $this->pay($cardId, $i)->assertOk();
        }
    }

    // ---------- Création ----------

    public function test_a_card_can_be_created(): void
    {
        $this->actingAs($this->user)->postJson('/api/cards', ['title' => ' Épargne voyage ', 'daily_amount' => 2_000, 'total_days' => 30])
            ->assertCreated()
            ->assertJsonPath('title', 'Épargne voyage')
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('paid_count', 0)
            ->assertJsonPath('next_day_index', 0)
            ->assertJsonPath('can_withdraw', false);
    }

    public function test_card_parameters_are_validated(): void
    {
        $this->actingAs($this->user);
        $this->postJson('/api/cards', ['title' => 'x', 'daily_amount' => 2000, 'total_days' => 30])->assertJsonValidationErrors('title');
        $this->postJson('/api/cards', ['title' => 'Ok', 'daily_amount' => 10, 'total_days' => 30])->assertJsonValidationErrors('daily_amount');
        $this->postJson('/api/cards', ['title' => 'Ok', 'daily_amount' => 5_000_000, 'total_days' => 30])->assertJsonValidationErrors('daily_amount');
        $this->postJson('/api/cards', ['title' => 'Ok', 'daily_amount' => 2000, 'total_days' => 1])->assertJsonValidationErrors('total_days');
        $this->postJson('/api/cards', ['title' => 'Ok', 'daily_amount' => 2000, 'total_days' => 9999])->assertJsonValidationErrors('total_days');
        $this->postJson('/api/cards', ['title' => 'Ok', 'daily_amount' => 2000.5, 'total_days' => 30])->assertJsonValidationErrors('daily_amount');
        $this->assertSame(0, SavingsCard::count());
    }

    public function test_the_number_of_active_cards_is_limited(): void
    {
        config(['tontine.card.max_active' => 2]);
        $this->createCard();
        $this->createCard();

        $this->actingAs($this->user)->postJson('/api/cards', ['title' => 'Trop', 'daily_amount' => 2000, 'total_days' => 5])->assertStatus(422);
        $this->assertSame(2, SavingsCard::count());
    }

    public function test_cards_require_authentication(): void
    {
        $this->getJson('/api/cards')->assertUnauthorized();
        $this->postJson('/api/cards', [])->assertUnauthorized();
    }

    // ---------- Cotisation ----------

    public function test_paying_ticks_the_next_box_and_debits_the_wallet(): void
    {
        $this->fund(10_000);
        $card = $this->createCard();

        $response = $this->pay($card, 0)->assertOk();

        $response->assertJsonPath('balance', 8_000)
            ->assertJsonPath('card.paid_count', 1)
            ->assertJsonPath('card.paid_total', 2_000)
            ->assertJsonPath('card.next_day_index', 1)
            ->assertJsonPath('card.paid_days', [0]);
        $this->assertSame(8_000, $this->balance());
    }

    public function test_boxes_must_be_ticked_in_order(): void
    {
        $this->fund(10_000);
        $card = $this->createCard();

        $this->pay($card, 2)->assertStatus(409)->assertJsonPath('code', 'WRONG_BOX');

        $this->assertSame(10_000, $this->balance());
        $this->assertSame(0, CardPayment::count());
    }

    public function test_a_double_tap_on_the_same_box_charges_only_once(): void
    {
        $this->fund(10_000);
        $card = $this->createCard();

        $this->pay($card, 0)->assertOk();
        $this->pay($card, 0)->assertStatus(409);

        $this->assertSame(8_000, $this->balance());
        $this->assertSame(1, CardPayment::count());
    }

    public function test_paying_without_enough_money_ticks_nothing(): void
    {
        $this->fund(1_500);
        $card = $this->createCard();

        $this->pay($card, 0)->assertStatus(422)->assertJsonPath('code', 'INSUFFICIENT_BALANCE');

        $this->assertSame(1_500, $this->balance());
        $this->assertSame(0, CardPayment::count());
        $this->assertSame(1, WalletTransaction::count()); // seulement la recharge de test
    }

    public function test_a_card_cannot_be_overpaid(): void
    {
        $this->fund(50_000);
        $card = $this->createCard();
        $this->payAll($card, 5);

        $this->pay($card, 5)->assertStatus(422);

        $this->assertSame(40_000, $this->balance());
    }

    public function test_the_day_index_is_required(): void
    {
        $card = $this->createCard();

        $this->actingAs($this->user)->postJson("/api/cards/{$card}/pay", [])->assertJsonValidationErrors('day_index');
        $this->actingAs($this->user)->postJson("/api/cards/{$card}/pay", ['day_index' => -1])->assertJsonValidationErrors('day_index');
    }

    // ---------- Retrait ----------

    public function test_a_completed_card_pays_out_everything_but_one_contribution(): void
    {
        $this->fund(10_000);
        $card = $this->createCard(['daily_amount' => 2_000, 'total_days' => 5]);
        $this->payAll($card, 5); // 10 000 cotisés, solde à 0

        $response = $this->actingAs($this->user)->postJson("/api/cards/{$card}/withdraw")->assertOk();

        // 10 000 cotisés − 2 000 de commission = 8 000 versés
        $response->assertJsonPath('commission', 2_000)
            ->assertJsonPath('payout', 8_000)
            ->assertJsonPath('balance', 8_000)
            ->assertJsonPath('card.status', 'completed')
            ->assertJsonPath('card.commission', 2_000)
            ->assertJsonPath('card.payout', 8_000);
        $this->assertSame(8_000, $this->balance());
    }

    public function test_the_spec_example_30_days_of_2000_pays_58000(): void
    {
        $this->fund(60_000);
        $card = $this->createCard(['daily_amount' => 2_000, 'total_days' => 30]);
        $this->payAll($card, 30);

        $this->actingAs($this->user)->postJson("/api/cards/{$card}/withdraw")->assertOk()->assertJsonPath('payout', 58_000);

        $this->assertSame(58_000, $this->balance());
    }

    public function test_withdrawal_can_be_restricted_to_complete_cards_by_configuration(): void
    {
        config(['tontine.card.early_withdrawal' => false]);
        $this->fund(10_000);
        $card = $this->createCard();
        $this->payAll($card, 3);

        $this->actingAs($this->user)->postJson("/api/cards/{$card}/withdraw")->assertStatus(422);

        $this->assertSame(4_000, $this->balance());
        $this->assertSame('active', SavingsCard::first()->status);
    }

    public function test_a_card_can_be_stopped_at_any_time_with_the_same_commission(): void
    {
        $this->fund(10_000);
        $card = $this->createCard();
        $this->payAll($card, 3); // 6 000 cotisés sur 5 cases

        $response = $this->actingAs($this->user)->postJson("/api/cards/{$card}/withdraw")->assertOk();

        // 6 000 cotisés − 2 000 de commission = 4 000 versés ; la carte est clôturée
        $response->assertJsonPath('commission', 2_000)->assertJsonPath('payout', 4_000)->assertJsonPath('card.status', 'completed');
        $this->assertSame(8_000, $this->balance()); // 4 000 restants + 4 000 versés
    }

    public function test_stopping_after_a_single_box_returns_nothing_but_closes_the_card(): void
    {
        $this->fund(10_000);
        $card = $this->createCard();
        $this->pay($card, 0)->assertOk(); // 2 000 cotisés : tout part en commission

        $this->actingAs($this->user)->postJson("/api/cards/{$card}/withdraw")->assertOk()
            ->assertJsonPath('commission', 2_000)->assertJsonPath('payout', 0);

        $this->assertSame(8_000, $this->balance());
        $this->assertSame('completed', SavingsCard::first()->status);
        $this->assertSame(0, WalletTransaction::where('type', 'card_withdrawal')->count()); // aucun crédit de 0
    }

    public function test_the_minimum_contribution_is_500_fcfa(): void
    {
        $this->actingAs($this->user)->postJson('/api/cards', ['title' => 'Mini', 'daily_amount' => 499, 'total_days' => 30])
            ->assertJsonValidationErrors('daily_amount');
        $this->actingAs($this->user)->postJson('/api/cards', ['title' => 'Mini', 'daily_amount' => 500, 'total_days' => 30])->assertCreated();
    }

    public function test_a_card_can_only_be_withdrawn_once(): void
    {
        $this->fund(10_000);
        $card = $this->createCard();
        $this->payAll($card, 5);

        $this->actingAs($this->user)->postJson("/api/cards/{$card}/withdraw")->assertOk();
        $this->actingAs($this->user)->postJson("/api/cards/{$card}/withdraw")->assertStatus(422);

        $this->assertSame(8_000, $this->balance());
        $this->assertSame(1, WalletTransaction::where('type', 'card_withdrawal')->count());
    }

    public function test_a_closed_card_cannot_be_paid_any_more(): void
    {
        $this->fund(10_000);
        $card = $this->createCard();
        $this->pay($card, 0)->assertOk();
        $this->actingAs($this->user)->postJson("/api/cards/{$card}/withdraw")->assertOk();

        $this->pay($card, 1)->assertStatus(422);
    }

    public function test_money_is_conserved_between_contributions_payout_and_commission(): void
    {
        $this->fund(10_000);
        $card = $this->createCard();
        $this->payAll($card, 5);
        $this->actingAs($this->user)->postJson("/api/cards/{$card}/withdraw")->assertOk();

        $record = SavingsCard::findOrFail($card);
        $contributed = (int) CardPayment::where('card_id', $card)->sum('amount');

        // Ce qui est cotisé = ce qui est versé + la commission de la plateforme
        $this->assertSame($contributed, $record->payout_amount + $record->commission_amount);
        // Le journal du portefeuille du compte (recharge incluse) se solde par la seule commission
        $this->assertSame(10_000 - $record->commission_amount, (int) WalletTransaction::where('user_id', $this->user->id)->sum('amount'));
        $this->assertSame($this->balance(), (int) WalletTransaction::where('user_id', $this->user->id)->sum('amount'));
    }

    // ---------- Isolation entre utilisateurs ----------

    public function test_a_user_cannot_see_pay_or_withdraw_another_users_card(): void
    {
        $this->fund(10_000);
        $card = $this->createCard();
        $this->payAll($card, 5);
        $intruder = User::factory()->create();
        $this->fund(10_000, $intruder);

        $this->actingAs($intruder)->getJson("/api/cards/{$card}")->assertNotFound();
        $this->pay($card, 0, $intruder)->assertNotFound();
        $this->actingAs($intruder)->postJson("/api/cards/{$card}/withdraw")->assertNotFound();
        $this->actingAs($intruder)->getJson('/api/cards')->assertOk()->assertJsonCount(0, 'data');

        $this->assertSame(10_000, $this->balance($intruder));
    }

    public function test_the_list_shows_active_cards_first_with_their_progress(): void
    {
        $this->fund(10_000);
        $closed = $this->createCard(['title' => 'Ancienne']);
        $this->pay($closed, 0)->assertOk();
        $this->actingAs($this->user)->postJson("/api/cards/{$closed}/withdraw")->assertOk();
        $active = $this->createCard(['title' => 'En cours']);
        $this->pay($active, 0)->assertOk();

        $this->actingAs($this->user)->getJson('/api/cards')->assertOk()
            ->assertJsonPath('data.0.title', 'En cours')
            ->assertJsonPath('data.0.paid_count', 1)
            ->assertJsonPath('data.1.title', 'Ancienne')
            ->assertJsonPath('data.1.status', 'completed');
    }

    public function test_the_database_refuses_a_box_ticked_twice(): void
    {
        $card = $this->createCard();
        $payment = fn () => (new CardPayment)->forceFill(['card_id' => $card, 'day_index' => 0, 'amount' => 2_000])->save();
        $payment();

        $this->expectException(\Illuminate\Database\QueryException::class);
        $payment();
    }

    // ---------- Rattrapage des jours manqués ----------

    private function payMany(string $cardId, int $dayIndex, int $count)
    {
        return $this->actingAs($this->user)->postJson("/api/cards/{$cardId}/pay", ['day_index' => $dayIndex, 'count' => $count]);
    }

    public function test_missed_days_are_counted_from_the_creation_date(): void
    {
        $this->fund(50_000);
        $card = $this->createCard(['total_days' => 30]);

        $this->actingAs($this->user)->getJson("/api/cards/{$card}")->assertJsonPath('days_behind', 1)->assertJsonPath('catch_up_amount', 2_000);

        $this->travel(4)->days();
        $this->actingAs($this->user)->getJson("/api/cards/{$card}")->assertJsonPath('days_behind', 5)->assertJsonPath('catch_up_amount', 10_000);

        $this->pay($card, 0)->assertOk();
        $this->actingAs($this->user)->getJson("/api/cards/{$card}")->assertJsonPath('days_behind', 4);
    }

    public function test_days_behind_never_exceeds_the_card_length(): void
    {
        $this->fund(50_000);
        $card = $this->createCard(['total_days' => 5]);

        $this->travel(40)->days();

        $this->actingAs($this->user)->getJson("/api/cards/{$card}")->assertJsonPath('days_behind', 5);
    }

    public function test_missed_days_can_be_caught_up_in_a_single_payment(): void
    {
        $this->fund(20_000);
        $card = $this->createCard(['total_days' => 10]);
        $this->travel(4)->days();

        $this->payMany($card, 0, 5)->assertOk()
            ->assertJsonPath('balance', 10_000)
            ->assertJsonPath('card.paid_count', 5)
            ->assertJsonPath('card.paid_days', [0, 1, 2, 3, 4])
            ->assertJsonPath('card.next_day_index', 5)
            ->assertJsonPath('card.days_behind', 0);

        // Un seul débit au journal, pour les 5 jours
        $this->assertSame(1, WalletTransaction::where('type', 'card_payment')->count());
        $this->assertSame(-10_000, (int) WalletTransaction::where('type', 'card_payment')->value('amount'));
    }

    public function test_a_catch_up_is_all_or_nothing_when_the_balance_is_short(): void
    {
        $this->fund(7_000); // 3 jours possibles, 5 demandés
        $card = $this->createCard(['total_days' => 10]);

        $this->payMany($card, 0, 5)->assertStatus(422)->assertJsonPath('code', 'INSUFFICIENT_BALANCE');

        $this->assertSame(7_000, $this->balance());
        $this->assertSame(0, CardPayment::count());
    }

    public function test_a_catch_up_cannot_exceed_the_remaining_boxes(): void
    {
        $this->fund(50_000);
        $card = $this->createCard(['total_days' => 5]);
        $this->payAll($card, 3);

        $this->payMany($card, 3, 3)->assertStatus(422); // il n'en reste que 2

        $this->assertSame(44_000, $this->balance());
        $this->assertSame(3, CardPayment::count());
    }

    public function test_a_catch_up_must_start_at_the_next_box(): void
    {
        $this->fund(50_000);
        $card = $this->createCard(['total_days' => 10]);

        $this->payMany($card, 2, 3)->assertStatus(409);

        $this->assertSame(0, CardPayment::count());
    }

    public function test_a_catch_up_count_must_be_a_positive_integer(): void
    {
        $card = $this->createCard();

        $this->payMany($card, 0, 0)->assertJsonValidationErrors('count');
        $this->payMany($card, 0, -2)->assertJsonValidationErrors('count');
    }

    public function test_a_catch_up_replayed_by_a_double_tap_charges_once(): void
    {
        $this->fund(20_000);
        $card = $this->createCard(['total_days' => 10]);

        $this->payMany($card, 0, 4)->assertOk();
        $this->payMany($card, 0, 4)->assertStatus(409);

        $this->assertSame(12_000, $this->balance());
    }
}
