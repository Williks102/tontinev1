<?php

namespace Tests\Feature;

use App\Models\Deposit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    private function as(User $u)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($u);
    }

    private function deposit(string $status, int $amount, bool $credited = false): Deposit
    {
        $d = new Deposit;
        $d->forceFill([
            'user_id' => $this->user->id, 'provider' => 'feexpay', 'provider_reference' => 'ref-'.uniqid(), 'amount' => $amount,
            'network' => 'mtn_ci', 'phone' => '+2250707070707', 'status' => $status, 'credited_at' => $credited ? now() : null,
        ])->save();

        return $d;
    }

    public function test_stats_only_count_confirmed_deposits_as_money_in(): void
    {
        $this->deposit(Deposit::SUCCEEDED, 10_000, true);
        $this->deposit(Deposit::PENDING, 99_000);
        $this->deposit(Deposit::FAILED, 50_000);
        $this->deposit(Deposit::REVIEW, 7_000);

        $this->as($this->admin)->getJson('/api/admin/stats')->assertOk()
            ->assertJsonPath('deposits_today_amount', 10_000)
            ->assertJsonPath('deposits_total_amount', 10_000)
            ->assertJsonPath('deposits_pending', 1)
            ->assertJsonPath('deposits_review', 1)
            ->assertJsonPath('new_users_7d', 2);
    }

    public function test_deposit_list_puts_review_first_and_hides_payment_data(): void
    {
        $this->deposit(Deposit::SUCCEEDED, 10_000, true);
        $this->deposit(Deposit::REVIEW, 7_000);

        $res = $this->as($this->admin)->getJson('/api/admin/deposits')->assertOk();
        $res->assertJsonPath('data.0.status', 'review')->assertJsonPath('data.0.user.full_name', $this->user->full_name);
        $json = $res->getContent();
        $this->assertStringNotContainsString('payment_url', $json);
        $this->assertStringNotContainsString('provider_reference', $json);
        $this->assertStringNotContainsString('+2250707070707', $json);

        $this->as($this->admin)->getJson('/api/admin/deposits?status=succeeded')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_deposit_list_is_admin_only_and_read_only(): void
    {
        $d = $this->deposit(Deposit::REVIEW, 7_000);

        $this->as($this->user)->getJson('/api/admin/deposits')->assertForbidden();
        $this->as($this->admin)->postJson("/api/admin/deposits/{$d->id}/approve")->assertNotFound();
        $this->assertSame(Deposit::REVIEW, $d->fresh()->status);
        $this->assertSame(0, $this->user->fresh()->balance);
    }

    public function test_deposit_list_is_paginated(): void
    {
        for ($i = 0; $i < 31; $i++) {
            $this->deposit(Deposit::SUCCEEDED, 1_000 + $i, true);
        }

        $this->as($this->admin)->getJson('/api/admin/deposits')->assertOk()->assertJsonCount(30, 'data')->assertJsonPath('has_more', true);
        $this->as($this->admin)->getJson('/api/admin/deposits?page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('has_more', false);
    }
}
