<?php

namespace Tests\Feature;

use App\Models\Bubble;
use App\Models\BubbleCycle;
use App\Models\CycleContribution;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\CycleService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bulle collective : cagnotte 20 000 FCFA, 4 positions → cotisation 5 000 + commission 500 = 5 500 par position et par tour.
 */
class BubbleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var User[] */
    private array $u = [];

    private int $funded = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        foreach (range(0, 3) as $i) {
            $this->u[$i] = User::factory()->create();
        }
    }

    private function fund(User $user, int $amount = 100_000): void
    {
        app(WalletService::class)->credit($user->id, $amount, 'deposit', 'Recharge test');
        $this->funded += $amount;
    }

    private function as(User $user)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    private function createBubble(array $overrides = []): string
    {
        return $this->as($this->admin)->postJson('/api/admin/bubbles', $overrides + [
            'name' => 'Bulle test', 'pot_amount' => 20_000, 'max_positions' => 4, 'period_unit' => 'days', 'period_value' => 7,
        ])->assertCreated()->json('id');
    }

    private function join(string $bubble, User $user, int $positions = 1)
    {
        return $this->as($user)->postJson("/api/bubbles/{$bubble}/join", ['positions' => $positions]);
    }

    /** Une bulle pleine : u0, u1, u2, u3 dans cet ordre, une position chacun. */
    private function fullBubble(): string
    {
        $id = $this->createBubble();
        foreach ($this->u as $user) {
            $this->join($id, $user)->assertOk();
        }

        return $id;
    }

    private function startedBubble(bool $fundAll = true): string
    {
        $id = $this->fullBubble();
        if ($fundAll) {
            foreach ($this->u as $user) {
                $this->fund($user);
            }
        }
        $this->as($this->admin)->postJson("/api/admin/bubbles/{$id}/start")->assertOk()->assertJsonPath('status', 'active');

        return $id;
    }

    private function pay(string $bubble, int $cycle, User $user)
    {
        return $this->as($user)->postJson("/api/bubbles/{$bubble}/cycles/{$cycle}/pay");
    }

    private function balance(User $user): int
    {
        return $user->fresh()->balance;
    }

    private function goToCycleEnd(string $bubble, int $cycle): void
    {
        $due = BubbleCycle::query()->where('bubble_id', $bubble)->where('cycle_number', $cycle)->firstOrFail()->due_at;
        $this->travelTo($due->copy()->addMinute());
    }

    /** Argent conservé : soldes + commissions encaissées = argent entré. */
    private function assertConserved(): void
    {
        $balances = (int) User::query()->sum('balance');
        $fees = (int) CycleContribution::query()->whereIn('status', ['paid', 'paid_late'])->sum('fee_amount');
        $pending = (int) CycleContribution::query()->where('status', 'paid')
            ->whereHas('cycle', fn ($q) => $q->where('status', 'pending'))->sum('base_amount');

        // Les cotisations d'un tour encore en cours ne sont pas encore versées : elles sont en séquestre chez la plateforme
        $this->assertSame($this->funded, $balances + $fees + $pending);
    }

    // ---------- Création ----------

    public function test_only_an_admin_can_create_a_bubble(): void
    {
        $this->as($this->u[0])->postJson('/api/admin/bubbles', ['name' => 'X', 'pot_amount' => 20_000, 'max_positions' => 4, 'period_unit' => 'days', 'period_value' => 7])
            ->assertForbidden();
        $this->as($this->u[0])->getJson('/api/admin/bubbles')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/admin/bubbles', [])->assertUnauthorized();
    }

    public function test_commission_is_added_on_top_of_the_contribution(): void
    {
        $this->as($this->admin)->postJson('/api/admin/bubbles', [
            'name' => 'Bulle', 'pot_amount' => 50_000, 'max_positions' => 10, 'period_unit' => 'month', 'period_value' => 1,
        ])->assertCreated()->assertJsonPath('contribution_amount', 5_000)->assertJsonPath('fee_amount', 500);

        $this->assertSame(1_000, Bubble::query()->firstOrFail()->commission_bps);
    }

    public function test_pot_must_divide_exactly_between_positions(): void
    {
        $this->as($this->admin)->postJson('/api/admin/bubbles', ['name' => 'Bulle', 'pot_amount' => 20_001, 'max_positions' => 4, 'period_unit' => 'days', 'period_value' => 7])
            ->assertStatus(422);
        $this->as($this->admin)->postJson('/api/admin/bubbles', ['name' => 'Bulle', 'pot_amount' => 1_000, 'max_positions' => 4, 'period_unit' => 'days', 'period_value' => 7])
            ->assertStatus(422); // cotisation de 250 < minimum
        $this->as($this->admin)->postJson('/api/admin/bubbles', ['name' => 'Bulle', 'pot_amount' => 20_000.5, 'max_positions' => 4, 'period_unit' => 'days', 'period_value' => 7])
            ->assertStatus(422);
        $this->assertSame(0, Bubble::query()->count());
    }

    // ---------- Adhésion ----------

    public function test_slots_follow_the_order_of_arrival(): void
    {
        $id = $this->createBubble();
        $this->join($id, $this->u[2])->assertOk()->assertJsonPath('my_slot_numbers', [1]);
        $this->join($id, $this->u[0], 2)->assertOk()->assertJsonPath('my_slot_numbers', [2, 3]);
        $this->join($id, $this->u[1])->assertOk()->assertJsonPath('status', 'ready')->assertJsonPath('filled_positions', 4);
    }

    public function test_a_member_cannot_exceed_the_positions_limit(): void
    {
        $id = $this->createBubble();
        $this->join($id, $this->u[0], 3)->assertStatus(422);
        $this->join($id, $this->u[0], 2)->assertOk();
        $this->join($id, $this->u[0], 1)->assertStatus(422);
        $this->assertSame(2, Bubble::query()->firstOrFail()->slots()->count());
    }

    public function test_a_full_bubble_refuses_new_members(): void
    {
        $id = $this->fullBubble();
        $newcomer = User::factory()->create();
        $this->join($id, $newcomer)->assertStatus(422);
    }

    public function test_leaving_before_the_go_renumbers_the_slots(): void
    {
        $id = $this->fullBubble();
        $this->as($this->u[1])->postJson("/api/bubbles/{$id}/leave")->assertOk()->assertJsonPath('status', 'filling')->assertJsonPath('filled_positions', 3);

        $numbers = Bubble::query()->findOrFail($id)->slots()->pluck('slot_number', 'user_id');
        $this->assertSame(1, $numbers[$this->u[0]->id]);
        $this->assertSame(2, $numbers[$this->u[2]->id]);
        $this->assertSame(3, $numbers[$this->u[3]->id]);
        $this->assertArrayNotHasKey($this->u[1]->id, $numbers->all());

        // Une nouvelle personne prend la dernière place
        $this->join($id, $this->u[1])->assertOk()->assertJsonPath('my_slot_numbers', [4]);
    }

    public function test_a_non_member_cannot_leave(): void
    {
        $id = $this->createBubble();
        $this->join($id, $this->u[0])->assertOk();
        $this->as($this->u[1])->postJson("/api/bubbles/{$id}/leave")->assertStatus(404);
    }

    // ---------- Go ----------

    public function test_go_requires_a_full_bubble_and_an_admin(): void
    {
        $id = $this->createBubble();
        $this->join($id, $this->u[0])->assertOk();

        $this->as($this->admin)->postJson("/api/admin/bubbles/{$id}/start")->assertStatus(409);
        $this->as($this->u[0])->postJson("/api/admin/bubbles/{$id}/start")->assertForbidden();
        $this->assertSame(0, BubbleCycle::query()->count());
    }

    public function test_go_creates_one_cycle_per_position_in_arrival_order(): void
    {
        $id = $this->createBubble();
        $this->join($id, $this->u[0], 2)->assertOk();
        $this->join($id, $this->u[1])->assertOk();
        $this->join($id, $this->u[2])->assertOk();
        $this->as($this->admin)->postJson("/api/admin/bubbles/{$id}/start")->assertOk();

        $cycles = BubbleCycle::query()->where('bubble_id', $id)->orderBy('cycle_number')->get();
        $this->assertSame([$this->u[0]->id, $this->u[0]->id, $this->u[1]->id, $this->u[2]->id], $cycles->pluck('beneficiary_user_id')->all());
        $this->assertTrue($cycles[1]->opens_at->equalTo($cycles[0]->due_at));

        // Le membre à 2 positions cotise 2 × 5 500 par tour
        $c = CycleContribution::query()->where('cycle_id', $cycles[0]->id)->where('user_id', $this->u[0]->id)->firstOrFail();
        $this->assertSame(10_000, $c->base_amount);
        $this->assertSame(1_000, $c->fee_amount);
        $this->assertSame(4, CycleContribution::query()->where('cycle_id', $cycles[0]->id)->sum('positions'));
    }

    public function test_a_started_bubble_cannot_be_left_cancelled_or_started_twice(): void
    {
        $id = $this->startedBubble();
        $this->as($this->u[3])->postJson("/api/bubbles/{$id}/leave")->assertStatus(409);
        $this->as($this->admin)->postJson("/api/admin/bubbles/{$id}/cancel")->assertStatus(409);
        $this->as($this->admin)->postJson("/api/admin/bubbles/{$id}/start")->assertStatus(409);
    }

    public function test_a_bubble_can_be_cancelled_before_the_go(): void
    {
        $id = $this->fullBubble();
        $this->as($this->admin)->postJson("/api/admin/bubbles/{$id}/cancel")->assertOk()->assertJsonPath('status', 'cancelled');
        $this->join($id, User::factory()->create())->assertNotFound(); // plus visible
    }

    // ---------- Cotisation ----------

    public function test_paying_a_cycle_debits_contribution_plus_commission(): void
    {
        $id = $this->startedBubble();

        $this->pay($id, 1, $this->u[1])->assertOk()->assertJsonPath('balance', 94_500);
        $this->assertSame(94_500, $this->balance($this->u[1]));

        $tx = WalletTransaction::query()->where('type', 'bubble_contribution')->firstOrFail();
        $this->assertSame(-5_500, $tx->amount);
    }

    public function test_a_cycle_cannot_be_paid_twice(): void
    {
        $id = $this->startedBubble();
        $this->pay($id, 1, $this->u[1])->assertOk();
        $this->pay($id, 1, $this->u[1])->assertStatus(409)->assertJsonPath('code', 'ALREADY_PAID');
        $this->assertSame(94_500, $this->balance($this->u[1]));
    }

    public function test_paying_without_enough_balance_changes_nothing(): void
    {
        $id = $this->startedBubble(false);
        $this->fund($this->u[1], 5_499);

        $this->pay($id, 1, $this->u[1])->assertStatus(422)->assertJsonPath('code', 'INSUFFICIENT_BALANCE');
        $this->assertSame(5_499, $this->balance($this->u[1]));
        $this->assertSame('due', CycleContribution::query()->where('user_id', $this->u[1]->id)->orderBy('created_at')->first()->status);
    }

    public function test_a_future_cycle_is_not_payable_yet(): void
    {
        $id = $this->startedBubble();
        $this->pay($id, 2, $this->u[1])->assertStatus(409)->assertJsonPath('code', 'CYCLE_NOT_OPEN');
        $this->assertSame(100_000, $this->balance($this->u[1]));
    }

    public function test_the_beneficiary_also_pays_during_their_turn(): void
    {
        $id = $this->startedBubble();
        $this->pay($id, 1, $this->u[0])->assertOk(); // u0 est le preneur du tour 1
        $this->assertSame(94_500, $this->balance($this->u[0]));
    }

    // ---------- Visibilité ----------

    public function test_a_started_bubble_is_invisible_to_non_members(): void
    {
        $id = $this->startedBubble();
        $stranger = User::factory()->create();

        $this->as($stranger)->getJson("/api/bubbles/{$id}")->assertNotFound();
        $this->pay($id, 1, $stranger)->assertNotFound();
        $this->as($stranger)->getJson('/api/bubbles')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_api_never_exposes_phones(): void
    {
        $id = $this->startedBubble();
        $json = $this->as($this->u[0])->getJson("/api/bubbles/{$id}")->assertOk()->getContent();
        foreach ($this->u as $user) {
            $this->assertStringNotContainsString($user->phone, $json);
        }
        $this->assertStringNotContainsString('password', $json);
    }

    // ---------- Clôture du tour ----------

    public function test_a_fully_paid_cycle_pays_the_whole_pot_to_the_beneficiary(): void
    {
        $id = $this->startedBubble();
        foreach ($this->u as $user) {
            $this->pay($id, 1, $user)->assertOk();
        }
        $this->assertConserved(); // avant clôture : argent en séquestre

        $this->goToCycleEnd($id, 1);
        $this->as($this->u[0])->getJson("/api/bubbles/{$id}")->assertOk()->assertJsonPath('current_cycle', 2); // clôture paresseuse

        // u0 : 100 000 − 5 500 + 20 000
        $this->assertSame(114_500, $this->balance($this->u[0]));
        $this->assertSame(94_500, $this->balance($this->u[1]));
        $cycle = BubbleCycle::query()->where('bubble_id', $id)->where('cycle_number', 1)->firstOrFail();
        $this->assertSame('paid', $cycle->status);
        $this->assertSame(20_000, $cycle->paid_out);
        $this->assertTrue((bool) $cycle->slot()->first()->has_received);
        $this->assertConserved();
        // La plateforme a gardé exactement 4 × 500
        $this->assertSame(2_000, (int) CycleContribution::query()->where('status', 'paid')->sum('fee_amount'));
    }

    public function test_unpaid_contributions_reduce_the_payout_and_the_platform_never_advances_money(): void
    {
        $id = $this->startedBubble();
        $this->pay($id, 1, $this->u[0])->assertOk();
        $this->pay($id, 1, $this->u[1])->assertOk();
        $this->pay($id, 1, $this->u[2])->assertOk(); // u3 ne paie pas

        $this->goToCycleEnd($id, 1);
        app(CycleService::class)->closeAllDue();

        $cycle = BubbleCycle::query()->where('bubble_id', $id)->where('cycle_number', 1)->firstOrFail();
        $this->assertSame('paid_partial', $cycle->status);
        $this->assertSame(15_000, $cycle->paid_out);
        $this->assertSame(100_000 - 5_500 + 15_000, $this->balance($this->u[0]));
        $this->assertConserved();
    }

    public function test_a_late_contribution_is_forwarded_to_the_beneficiary_and_keeps_the_fee(): void
    {
        $id = $this->startedBubble();
        foreach ([0, 1, 2] as $i) {
            $this->pay($id, 1, $this->u[$i])->assertOk();
        }
        $this->goToCycleEnd($id, 1);
        app(CycleService::class)->closeAllDue();
        $before = $this->balance($this->u[0]);

        $this->pay($id, 1, $this->u[3])->assertOk();

        $this->assertSame($before + 5_000, $this->balance($this->u[0])); // la cotisation, pas la commission
        $this->assertSame(94_500, $this->balance($this->u[3]));
        $cycle = BubbleCycle::query()->where('bubble_id', $id)->where('cycle_number', 1)->firstOrFail();
        $this->assertSame('paid', $cycle->status);
        $this->assertSame(20_000, $cycle->paid_out);
        $this->assertSame('paid_late', CycleContribution::query()->where('cycle_id', $cycle->id)->where('user_id', $this->u[3]->id)->firstOrFail()->status);
        $this->assertConserved();
    }

    public function test_closing_twice_pays_once(): void
    {
        $id = $this->startedBubble();
        foreach ($this->u as $user) {
            $this->pay($id, 1, $user)->assertOk();
        }
        $this->goToCycleEnd($id, 1);

        $this->assertSame(1, app(CycleService::class)->closeDue($id));
        $this->assertSame(0, app(CycleService::class)->closeDue($id));
        $this->assertFalse(app(CycleService::class)->close($id, 1));
        $this->as($this->admin)->postJson("/api/admin/bubbles/{$id}/cycles/1/close")->assertOk()->assertJsonPath('closed', false);

        $this->assertSame(1, WalletTransaction::query()->where('type', 'bubble_payout')->count());
        $this->assertSame(114_500, $this->balance($this->u[0]));
    }

    public function test_a_cycle_with_no_contribution_pays_nothing(): void
    {
        $id = $this->startedBubble();
        $this->goToCycleEnd($id, 1);
        app(CycleService::class)->closeAllDue();

        $cycle = BubbleCycle::query()->where('bubble_id', $id)->where('cycle_number', 1)->firstOrFail();
        $this->assertSame('paid_partial', $cycle->status);
        $this->assertSame(0, $cycle->paid_out);
        $this->assertSame(0, WalletTransaction::query()->where('type', 'bubble_payout')->count());
        $this->assertSame(4 * 100_000, (int) User::query()->whereIn('id', collect($this->u)->pluck('id'))->sum('balance'));
    }

    public function test_arrears_are_taken_from_the_beneficiary_pot_and_forwarded(): void
    {
        $id = $this->startedBubble();
        // Tour 1 : u1 ne paie pas
        foreach ([0, 2, 3] as $i) {
            $this->pay($id, 1, $this->u[$i])->assertOk();
        }
        $this->goToCycleEnd($id, 1);
        app(CycleService::class)->closeAllDue();
        $this->assertSame(100_000 - 5_500 + 15_000, $this->balance($this->u[0]));

        // Tour 2 : u1 est le preneur, tout le monde cotise (u1 aussi)
        foreach ($this->u as $user) {
            $this->pay($id, 2, $user)->assertOk();
        }
        $this->goToCycleEnd($id, 2);
        app(CycleService::class)->closeAllDue();

        // u1 : −5 500 (tour 2) + 20 000 (cagnotte) − 5 500 (arriéré tour 1)
        $this->assertSame(100_000 - 5_500 + 20_000 - 5_500, $this->balance($this->u[1]));
        // u0 reçoit la cotisation en retard du tour 1
        $this->assertSame(100_000 - 5_500 + 15_000 - 5_500 + 5_000, $this->balance($this->u[0]));
        $this->assertSame('paid', BubbleCycle::query()->where('bubble_id', $id)->where('cycle_number', 1)->firstOrFail()->status);
        $this->assertSame('paid_late', CycleContribution::query()->whereHas('cycle', fn ($q) => $q->where('cycle_number', 1))->where('user_id', $this->u[1]->id)->firstOrFail()->status);
        $this->assertConserved();
    }

    public function test_arrears_not_fully_covered_are_not_taken(): void
    {
        $id = $this->startedBubble();
        // Tour 1 : seul u0 cotise ; u1 doit 5 500 sur le tour 1
        $this->pay($id, 1, $this->u[0])->assertOk();
        $this->goToCycleEnd($id, 1);
        app(CycleService::class)->closeAllDue();

        // Tour 2 : seul u0 cotise, le preneur u1 reçoit 5 000, soit moins que sa dette de 5 500
        $this->pay($id, 2, $this->u[0])->assertOk();
        $this->goToCycleEnd($id, 2);
        app(CycleService::class)->closeAllDue();

        $this->assertSame(100_000 + 5_000, $this->balance($this->u[1])); // payout intact, aucune dette partielle
        $this->assertSame('due', CycleContribution::query()->whereHas('cycle', fn ($q) => $q->where('cycle_number', 1))->where('user_id', $this->u[1]->id)->firstOrFail()->status);
        $this->assertSame(0, WalletTransaction::query()->where('type', 'bubble_arrears')->count());
    }

    public function test_the_bubble_completes_after_the_last_cycle(): void
    {
        $id = $this->startedBubble();
        foreach (range(1, 4) as $n) {
            $this->goToCycleEnd($id, $n);
            foreach ($this->u as $user) {
                $this->travelTo(BubbleCycle::query()->where('bubble_id', $id)->where('cycle_number', $n)->firstOrFail()->opens_at->copy()->addMinute());
                $this->pay($id, $n, $user)->assertOk();
            }
            $this->goToCycleEnd($id, $n);
            app(CycleService::class)->closeAllDue();
        }

        $this->assertSame('completed', Bubble::query()->findOrFail($id)->status);
        $this->assertSame(4, BubbleCycle::query()->where('status', 'paid')->count());
        // Chacun a reçu une fois 20 000 et payé 4 × 5 500
        foreach ($this->u as $user) {
            $this->assertSame(100_000 + 20_000 - 22_000, $this->balance($user));
        }
        $this->assertConserved();
        $this->assertSame(8_000, (int) CycleContribution::query()->sum('fee_amount'));
    }

    public function test_the_scheduler_command_closes_due_cycles(): void
    {
        $id = $this->startedBubble();
        $this->pay($id, 1, $this->u[1])->assertOk();
        $this->goToCycleEnd($id, 1);

        $this->artisan('bubbles:close-due')->assertSuccessful();
        $this->assertSame('paid_partial', BubbleCycle::query()->where('bubble_id', $id)->where('cycle_number', 1)->firstOrFail()->status);
        $this->assertSame(100_000 + 5_000, $this->balance($this->u[0]));
    }

    public function test_an_admin_cannot_close_a_cycle_that_has_not_opened(): void
    {
        $id = $this->startedBubble();
        $this->as($this->admin)->postJson("/api/admin/bubbles/{$id}/cycles/3/close")->assertStatus(409);
    }

    public function test_the_ledger_stays_immutable_for_bubble_movements(): void
    {
        $id = $this->startedBubble();
        $this->pay($id, 1, $this->u[1])->assertOk();
        $tx = WalletTransaction::query()->where('type', 'bubble_contribution')->firstOrFail();

        $this->expectException(\Illuminate\Database\QueryException::class);
        \Illuminate\Support\Facades\DB::table('wallet_transactions')->where('id', $tx->id)->update(['amount' => -1]);
    }
}
