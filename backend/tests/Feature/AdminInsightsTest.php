<?php

namespace Tests\Feature;

use App\Models\Deposit;
use App\Models\SavingsCard;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\CardService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminInsightsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Africa/Abidjan')->setTime(12, 0));
        $this->user = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
        app(WalletService::class)->credit($this->user->id, 100_000, 'deposit', 'Recharge test');
    }

    private function as(User $u)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($u);
    }

    private function deposit(string $status, int $amount, $creditedAt): void
    {
        (new Deposit)->forceFill([
            'user_id' => $this->user->id, 'provider' => 'feexpay', 'provider_reference' => 'ref-'.uniqid(), 'amount' => $amount,
            'network' => 'mtn_ci', 'phone' => '+2250707070707', 'status' => $status, 'credited_at' => $creditedAt,
        ])->save();
    }

    public function test_every_day_is_present_and_amounts_are_grouped_per_day(): void
    {
        $this->deposit(Deposit::SUCCEEDED, 10_000, now());
        $this->deposit(Deposit::SUCCEEDED, 5_000, now());
        $this->deposit(Deposit::SUCCEEDED, 3_000, now()->subDays(2));
        $this->deposit(Deposit::PENDING, 99_000, null);          // jamais compté
        $this->deposit(Deposit::SUCCEEDED, 7_000, now()->subDays(40)); // hors période de 7 jours

        $res = $this->as($this->admin)->getJson('/api/admin/insights?days=7')->assertOk()
            ->assertJsonPath('days', 7)->assertJsonCount(7, 'rows');

        $rows = collect($res->json('rows'))->keyBy('date');
        $today = now()->toDateString();
        $this->assertSame(15_000, $rows[$today]['deposits_amount']);
        $this->assertSame(2, $rows[$today]['deposits_count']);
        $this->assertSame(3_000, $rows[now()->subDays(2)->toDateString()]['deposits_amount']);
        $this->assertSame(0, $rows[now()->subDay()->toDateString()]['deposits_amount']);
        $this->assertSame($today, $res->json('to'));
    }

    public function test_card_commission_is_counted_on_the_day_the_card_is_withdrawn(): void
    {
        config(['tontine.card.early_withdrawal' => true]);
        $service = app(CardService::class);
        $card = $service->create($this->user, 'Projet', 1_000, 30);
        $service->pay($this->user, $card->id, 0);
        $service->pay($this->user, $card->id, 1);
        $active = $service->create($this->user, 'En cours', 1_000, 30);
        $service->pay($this->user, $active->id, 0);

        $service->withdraw($this->user, $card->id);

        $today = collect($this->as($this->admin)->getJson('/api/admin/insights')->assertOk()->json('rows'))->last();
        $this->assertSame(1_000, $today['card_fees']);
        $this->assertSame(0, $today['bubble_fees']);
        $this->assertSame(1_000, $today['fees_total']);
        $this->assertSame(SavingsCard::ACTIVE, $active->fresh()->status);
    }

    public function test_paid_withdrawals_new_users_and_previous_period(): void
    {
        (new Withdrawal)->forceFill([
            'user_id' => $this->user->id, 'amount' => 4_000, 'status' => Withdrawal::PAID, 'paid_at' => now(),
            'network' => 'mtn_ci', 'phone' => '+2250707070707',
        ])->save();
        $this->deposit(Deposit::SUCCEEDED, 8_000, now()->subDays(10)); // période précédente (7 j avant les 7 derniers jours)

        $res = $this->as($this->admin)->getJson('/api/admin/insights?days=7')->assertOk();
        $last = collect($res->json('rows'))->last();

        $this->assertSame(4_000, $last['withdrawals_paid_amount']);
        $this->assertSame(2, $last['new_users']);                 // le client et l'admin créés aujourd'hui
        $this->assertSame(8_000, $res->json('previous.deposits_amount'));
    }

    public function test_period_is_validated_and_route_is_admin_only(): void
    {
        $this->as($this->admin)->getJson('/api/admin/insights?days=15')->assertStatus(422);
        $this->as($this->user)->getJson('/api/admin/insights')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/admin/insights')->assertUnauthorized();
    }
}
