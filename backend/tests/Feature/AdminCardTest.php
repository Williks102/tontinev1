<?php

namespace Tests\Feature;

use App\Models\SavingsCard;
use App\Models\User;
use App\Services\CardService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['full_name' => 'Awa Koné']);
        $this->admin = User::factory()->admin()->create();
        app(WalletService::class)->credit($this->user->id, 100_000, 'deposit', 'Recharge test');
    }

    private function as(User $u)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($u);
    }

    private function card(string $title = 'Projet moto', int $paid = 2): SavingsCard
    {
        $service = app(CardService::class);
        $card = $service->create($this->user, $title, 1_000, 30);
        for ($i = 0; $i < $paid; $i++) {
            $service->pay($this->user, $card->id, $i);
        }

        return $card;
    }

    public function test_list_shows_progress_and_owner_name_only(): void
    {
        $this->card();

        $res = $this->as($this->admin)->getJson('/api/admin/cards')->assertOk()
            ->assertJsonPath('data.0.title', 'Projet moto')
            ->assertJsonPath('data.0.user.full_name', 'Awa Koné')
            ->assertJsonPath('data.0.paid_count', 2)
            ->assertJsonPath('data.0.paid_total', 2_000)
            ->assertJsonPath('counts.active', 1);

        $json = $res->getContent();
        $this->assertStringNotContainsString($this->user->phone, $json);
        $this->assertStringNotContainsString('password', $json);
    }

    public function test_filter_and_search(): void
    {
        $this->card('Projet moto');
        $this->card('Fêtes');

        $this->as($this->admin)->getJson('/api/admin/cards?q=fêtes')->assertOk()->assertJsonCount(1, 'data');
        $this->as($this->admin)->getJson('/api/admin/cards?q=kon')->assertOk()->assertJsonCount(2, 'data');
        $this->as($this->admin)->getJson('/api/admin/cards?status=completed')->assertOk()->assertJsonCount(0, 'data');
        $this->as($this->admin)->getJson('/api/admin/cards?status=active')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_detail_lists_paid_boxes(): void
    {
        $card = $this->card(paid: 3);

        $this->as($this->admin)->getJson("/api/admin/cards/{$card->id}")->assertOk()
            ->assertJsonPath('paid_days', [0, 1, 2])
            ->assertJsonPath('user.full_name', 'Awa Koné');
    }

    public function test_admin_only_and_read_only(): void
    {
        $card = $this->card();
        $balance = $this->user->fresh()->balance;

        $this->as($this->user)->getJson('/api/admin/cards')->assertForbidden();
        $this->as($this->user)->getJson("/api/admin/cards/{$card->id}")->assertForbidden();
        $this->as($this->admin)->postJson("/api/admin/cards/{$card->id}/pay")->assertStatus(404);
        $this->as($this->admin)->deleteJson("/api/admin/cards/{$card->id}")->assertStatus(405);
        $this->assertSame($balance, $this->user->fresh()->balance);
        $this->assertSame(2, $card->payments()->count());
    }

    public function test_unknown_card_is_404(): void
    {
        $this->as($this->admin)->getJson('/api/admin/cards/'.fake()->uuid())->assertNotFound();
    }
}
