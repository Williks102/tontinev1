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

    public function test_month_compares_with_the_same_number_of_days_last_month(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-03-31 12:00', 'Africa/Abidjan'));
        $this->deposit(Deposit::SUCCEEDED, 10_000, '2026-03-01 09:00:00');
        $this->deposit(Deposit::SUCCEEDED, 4_000, '2026-02-28 09:00:00');  // fin de février : comptée
        $this->deposit(Deposit::SUCCEEDED, 6_000, '2026-02-01 09:00:00');
        $this->deposit(Deposit::SUCCEEDED, 9_000, '2026-01-31 09:00:00');  // avant la période de comparaison

        $res = $this->as($this->admin)->getJson('/api/admin/insights?period=month')->assertOk();

        $res->assertJsonPath('period', 'month')->assertJsonPath('from', '2026-03-01')->assertJsonPath('to', '2026-03-31')
            ->assertJsonPath('previous_from', '2026-02-01')->assertJsonPath('previous_to', '2026-02-28')
            ->assertJsonCount(31, 'rows')
            ->assertJsonPath('previous.deposits_amount', 10_000);
        $this->assertSame(10_000, collect($res->json('rows'))->sum('deposits_amount'));
    }

    public function test_week_starts_on_monday_and_day_compares_with_yesterday(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-03 15:00', 'Africa/Abidjan')); // jeudi
        $this->deposit(Deposit::SUCCEEDED, 1_000, '2026-12-03 10:00:00');
        $this->deposit(Deposit::SUCCEEDED, 2_000, '2026-12-01 10:00:00');  // mardi
        $this->deposit(Deposit::SUCCEEDED, 5_000, '2026-11-29 10:00:00');  // dimanche : semaine précédente
        $this->deposit(Deposit::SUCCEEDED, 3_000, '2026-11-25 10:00:00');  // mercredi précédent : comparé au mercredi de cette semaine

        $week = $this->as($this->admin)->getJson('/api/admin/insights?period=week')->assertOk();
        $week->assertJsonPath('from', '2026-11-30')->assertJsonCount(4, 'rows')
            ->assertJsonPath('previous_from', '2026-11-23')->assertJsonPath('previous_to', '2026-11-26')
            ->assertJsonPath('previous.deposits_amount', 3_000);
        $this->assertSame(3_000, collect($week->json('rows'))->sum('deposits_amount'));

        $day = $this->as($this->admin)->getJson('/api/admin/insights?period=day')->assertOk();
        $day->assertJsonCount(1, 'rows')->assertJsonPath('previous_from', '2026-12-02')->assertJsonPath('rows.0.deposits_amount', 1_000);
    }

    public function test_period_is_validated_and_route_is_admin_only(): void
    {
        $this->as($this->admin)->getJson('/api/admin/insights?days=15')->assertStatus(422);
        $this->as($this->admin)->getJson('/api/admin/insights?period=year')->assertStatus(422);
        $this->as($this->user)->getJson('/api/admin/insights')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/admin/insights')->assertUnauthorized();
    }
}
