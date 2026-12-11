<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Device;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\Withdrawal;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WithdrawalTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
        app(WalletService::class)->credit($this->user->id, 50_000, 'deposit', 'Recharge test');
    }

    private function as(User $u)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($u);
    }

    private function request(int $amount = 20_000, ?User $user = null)
    {
        return $this->as($user ?? $this->user)->postJson('/api/withdrawals', ['amount' => $amount, 'network' => 'mtn_ci', 'phone' => '0707070707', 'password' => 'password']);
    }

    private function balance(?User $u = null): int
    {
        return ($u ?? $this->user)->fresh()->balance;
    }

    private function review(string $id, string $action, array $body = [], ?User $by = null)
    {
        return $this->as($by ?? $this->admin)->postJson("/api/admin/withdrawals/{$id}/{$action}", $body);
    }

    public function test_a_request_debits_the_wallet_immediately(): void
    {
        $this->request(20_000)->assertCreated()->assertJsonPath('balance', 30_000)->assertJsonPath('withdrawal.status', 'pending')->assertJsonPath('withdrawal.phone', '+2250707070707');
        $this->assertSame(30_000, $this->balance());
        $this->assertSame(-20_000, WalletTransaction::query()->where('type', 'withdrawal')->firstOrFail()->amount);
    }

    public function test_amount_limits_and_balance_are_enforced(): void
    {
        $this->request(999)->assertStatus(422);
        $this->request(500_001)->assertStatus(422);
        $this->request(50_001)->assertStatus(422)->assertJsonPath('code', 'INSUFFICIENT_BALANCE');
        $this->as($this->user)->postJson('/api/withdrawals', ['amount' => 5_000, 'network' => 'nope', 'phone' => '0707070707', 'password' => 'password'])->assertStatus(422);
        $this->as($this->user)->postJson('/api/withdrawals', ['amount' => 5_000, 'network' => 'mtn_ci', 'phone' => '123'])->assertStatus(422);
        $this->assertSame(50_000, $this->balance());
        $this->assertSame(0, Withdrawal::query()->count());
    }

    public function test_an_insufficient_request_leaves_no_trace(): void
    {
        $this->request(60_000)->assertStatus(422);
        $this->assertSame(0, Withdrawal::query()->count()); // la demande est annulée avec le débit refusé
    }

    public function test_pending_requests_are_limited(): void
    {
        foreach (range(1, 3) as $_) {
            $this->request(1_000)->assertCreated();
        }
        $this->request(1_000)->assertStatus(409)->assertJsonPath('code', 'TOO_MANY_PENDING');
        $this->assertSame(47_000, $this->balance());
    }

    public function test_the_user_can_cancel_a_pending_request_and_is_refunded_once(): void
    {
        $id = $this->request()->json('withdrawal.id');
        $this->as($this->user)->postJson("/api/withdrawals/{$id}/cancel")->assertOk()->assertJsonPath('balance', 50_000);
        $this->as($this->user)->postJson("/api/withdrawals/{$id}/cancel")->assertStatus(409);
        $this->assertSame(50_000, $this->balance());
    }

    public function test_another_user_cannot_cancel_it(): void
    {
        $id = $this->request()->json('withdrawal.id');
        $this->as(User::factory()->create())->postJson("/api/withdrawals/{$id}/cancel")->assertNotFound();
        $this->assertSame('pending', Withdrawal::query()->findOrFail($id)->status);
    }

    public function test_only_an_admin_can_review(): void
    {
        $id = $this->request()->json('withdrawal.id');
        $this->review($id, 'approve', [], $this->user)->assertForbidden();
        $this->review($id, 'reject', ['reason' => 'test'], $this->user)->assertForbidden();
        $this->as($this->user)->getJson('/api/admin/withdrawals')->assertForbidden();
        $this->assertSame('pending', Withdrawal::query()->findOrFail($id)->status);
    }

    public function test_approve_then_paid_is_final_and_pays_nothing_more_to_the_wallet(): void
    {
        $id = $this->request()->json('withdrawal.id');
        $this->review($id, 'paid', ['payout_reference' => 'MTN-123'])->assertStatus(409); // pas encore validé
        $this->review($id, 'approve')->assertOk()->assertJsonPath('status', 'approved');
        $this->review($id, 'approve')->assertStatus(409);
        $this->review($id, 'paid')->assertStatus(422); // référence obligatoire
        $this->review($id, 'paid', ['payout_reference' => 'MTN-123'])->assertOk()->assertJsonPath('status', 'paid')->assertJsonPath('payout_reference', 'MTN-123');

        // Un retrait payé ne se refuse ni ne s'annule plus : pas de remboursement après envoi
        $this->review($id, 'reject', ['reason' => 'trop tard'])->assertStatus(409);
        $this->as($this->user)->postJson("/api/withdrawals/{$id}/cancel")->assertStatus(409);
        $this->assertSame(30_000, $this->balance());
        $this->assertSame(0, WalletTransaction::query()->where('type', 'withdrawal_refund')->count());
    }

    public function test_reject_refunds_once_even_when_replayed(): void
    {
        $id = $this->request()->json('withdrawal.id');
        $this->review($id, 'reject')->assertStatus(422); // motif obligatoire
        $this->review($id, 'reject', ['reason' => 'Numéro invalide'])->assertOk()->assertJsonPath('status', 'rejected');
        $this->review($id, 'reject', ['reason' => 'Numéro invalide'])->assertStatus(409);

        $this->assertSame(50_000, $this->balance());
        $this->assertSame(1, WalletTransaction::query()->where('type', 'withdrawal_refund')->count());
    }

    public function test_an_approved_withdrawal_can_still_be_rejected_with_refund(): void
    {
        $id = $this->request()->json('withdrawal.id');
        $this->review($id, 'approve')->assertOk();
        $this->review($id, 'reject', ['reason' => 'Transfert impossible'])->assertOk();
        $this->assertSame(50_000, $this->balance());
    }

    public function test_an_admin_cannot_process_their_own_withdrawal(): void
    {
        app(WalletService::class)->credit($this->admin->id, 10_000, 'deposit', 'Recharge test');
        $id = $this->request(5_000, $this->admin)->assertCreated()->json('withdrawal.id');
        $this->review($id, 'approve')->assertStatus(403)->assertJsonPath('code', 'OWN_WITHDRAWAL');
    }

    public function test_the_money_is_conserved_across_the_whole_lifecycle(): void
    {
        $a = $this->request(10_000)->json('withdrawal.id');
        $b = $this->request(15_000)->json('withdrawal.id');
        $c = $this->request(5_000)->json('withdrawal.id');
        $this->review($a, 'approve')->assertOk();
        $this->review($a, 'paid', ['payout_reference' => 'REF-A'])->assertOk();
        $this->review($b, 'reject', ['reason' => 'refus'])->assertOk();
        $this->as($this->user)->postJson("/api/withdrawals/{$c}/cancel")->assertOk();

        // Seul le retrait payé a quitté la plateforme
        $this->assertSame(40_000, $this->balance());
        $this->assertSame(10_000, (int) Withdrawal::query()->where('status', 'paid')->sum('amount'));
    }

    public function test_concurrent_requests_cannot_exceed_the_balance(): void
    {
        // Deux demandes qui, ensemble, dépassent le solde : une seule passe
        $svc = app(WithdrawalService::class);
        $svc->request($this->user, 30_000, 'mtn_ci', '+2250707070707');
        try {
            $svc->request($this->user, 30_000, 'mtn_ci', '+2250707070707');
            $this->fail('La seconde demande aurait dû être refusée.');
        } catch (\App\Exceptions\WithdrawalException $e) {
            $this->assertSame('INSUFFICIENT_BALANCE', $e->errorCode);
        }
        $this->assertSame(20_000, $this->balance());
        $this->assertSame(1, Withdrawal::query()->count());
    }

    public function test_admin_actions_are_audited_and_the_audit_log_is_immutable(): void
    {
        $id = $this->request()->json('withdrawal.id');
        $this->review($id, 'approve')->assertOk();

        $log = AuditLog::query()->firstOrFail();
        $this->assertSame('withdrawal.approve', $log->action);
        $this->assertSame($this->admin->id, $log->admin_id);

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('audit_logs')->where('id', $log->id)->delete();
    }

    public function test_the_withdrawal_list_only_shows_my_own(): void
    {
        $this->request()->assertCreated();
        $other = User::factory()->create();
        app(WalletService::class)->credit($other->id, 10_000, 'deposit', 'Recharge test');
        $this->request(2_000, $other)->assertCreated();

        $this->as($this->user)->getJson('/api/withdrawals')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.user');
        $this->as($this->admin)->getJson('/api/admin/withdrawals')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.user.full_name', fn ($n) => is_string($n));
    }

    // ---------- Administration ----------

    public function test_a_banned_user_is_logged_out_and_admins_cannot_be_banned(): void
    {
        $token = $this->user->createToken('t')->plainTextToken;
        $this->as($this->admin)->postJson("/api/admin/users/{$this->user->id}/ban")->assertOk()->assertJsonPath('is_banned', true);
        $this->assertSame(0, $this->user->tokens()->count());
        $this->assertNotEmpty($token);

        $this->as($this->admin)->postJson("/api/admin/users/{$this->admin->id}/ban")->assertForbidden();
        $this->as($this->admin)->postJson("/api/admin/users/{$this->user->id}/unban")->assertOk()->assertJsonPath('is_banned', false);
        $this->as($this->user)->postJson("/api/admin/users/{$this->admin->id}/ban")->assertForbidden();
    }

    public function test_admin_user_list_never_exposes_the_password(): void
    {
        $json = $this->as($this->admin)->getJson('/api/admin/users?q='.substr($this->user->phone, -6))->assertOk()->getContent();
        $this->assertStringNotContainsString('password', $json);
        $this->assertStringContainsString($this->user->full_name, $json);
    }

    public function test_admin_stats(): void
    {
        $this->request(10_000)->assertCreated();
        $this->as($this->admin)->getJson('/api/admin/stats')->assertOk()
            ->assertJsonPath('pending_withdrawals', 1)->assertJsonPath('withdrawals_in_progress_amount', 10_000)->assertJsonPath('wallet_total', 40_000);
        $this->as($this->user)->getJson('/api/admin/stats')->assertForbidden();
    }

    // ---------- Push ----------

    public function test_device_tokens_are_registered_and_follow_the_last_user(): void
    {
        $token = str_repeat('a', 40);
        $this->as($this->user)->postJson('/api/devices', ['push_token' => $token])->assertCreated();
        $this->as($this->admin)->postJson('/api/devices', ['push_token' => $token])->assertCreated();
        $this->assertSame(1, Device::query()->count());
        $this->assertSame($this->admin->id, Device::query()->firstOrFail()->user_id);

        $this->as($this->user)->deleteJson('/api/devices', ['push_token' => $token])->assertOk();
        $this->assertSame(1, Device::query()->count()); // pas le sien : intact
        $this->as($this->admin)->deleteJson('/api/devices', ['push_token' => $token])->assertOk();
        $this->assertSame(0, Device::query()->count());
    }

    public function test_push_is_silent_without_firebase_and_never_breaks_the_action(): void
    {
        config(['tontine.push.firebase_credentials' => null]);
        \Illuminate\Support\Facades\Http::fake();
        $id = $this->request()->json('withdrawal.id');
        $this->review($id, 'approve')->assertOk();
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_a_failing_push_service_does_not_break_the_approval(): void
    {
        config(['tontine.push.firebase_credentials' => json_encode(['project_id' => 'p', 'client_email' => 'x@y', 'private_key' => 'not-a-key'])]);
        Device::query()->forceCreate(['user_id' => $this->user->id, 'push_token' => str_repeat('b', 40)]);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('boom', 500)]);

        $id = $this->request()->json('withdrawal.id');
        $this->review($id, 'approve')->assertOk()->assertJsonPath('status', 'approved');
    }

    public function test_reminder_command_runs(): void
    {
        $this->artisan('reminders:send')->assertSuccessful();
    }

    public function test_a_withdrawal_needs_the_password_and_a_wrong_one_moves_nothing(): void
    {
        $body = ['amount' => 20_000, 'network' => 'mtn_ci', 'phone' => '0707070707'];

        $this->as($this->user)->postJson('/api/withdrawals', $body)->assertStatus(422)->assertJsonValidationErrors('password');
        $this->as($this->user)->postJson('/api/withdrawals', $body + ['password' => 'faux'])->assertStatus(422)->assertJsonPath('errors.password.0', 'Mot de passe incorrect.');
        $this->assertSame(50_000, $this->balance());
        $this->assertSame(0, Withdrawal::query()->count());

        $this->as($this->user)->postJson('/api/withdrawals', $body + ['password' => 'password'])->assertCreated();
        $this->assertSame(30_000, $this->balance());
    }

    public function test_repeated_wrong_passwords_lock_the_attempts_for_a_while(): void
    {
        $body = ['amount' => 20_000, 'network' => 'mtn_ci', 'phone' => '0707070707'];
        for ($i = 0; $i < 5; $i++) {
            $this->as($this->user)->postJson('/api/withdrawals', $body + ['password' => 'faux'])->assertStatus(422);
        }

        // Même le bon mot de passe est refusé pendant le blocage, et aucun argent ne bouge
        $this->as($this->user)->postJson('/api/withdrawals', $body + ['password' => 'password'])->assertStatus(429);
        $this->assertSame(50_000, $this->balance());
    }

    public function test_identity_verification_is_required_above_the_threshold_by_default(): void
    {
        // phpunit.xml neutralise le réglage pour les autres tests : on contrôle ici que la valeur par défaut livrée est « exigée »
        $this->assertStringContainsString("env('IDENTITY_REQUIRED_FOR_WITHDRAWAL', true)", file_get_contents(config_path('tontine.php')));

        config(['tontine.identity.required_for_withdrawal' => true]);
        app(WalletService::class)->credit($this->user->id, 100_000, 'deposit', 'Recharge test');

        // Sous le seuil (50 000 par retrait) : le mot de passe suffit, même sans identité vérifiée
        $this->request(50_000)->assertCreated();
        // Au-dessus : identité vérifiée exigée, et rien n'est débité tant qu'elle ne l'est pas
        $before = $this->balance();
        $this->request(50_001)->assertForbidden()->assertJsonPath('code', 'IDENTITY_NOT_VERIFIED');
        $this->assertSame($before, $this->balance());

        $this->user->forceFill(['identity_status' => 'verified'])->save();
        $this->request(50_001)->assertCreated();
        $this->assertSame($before - 50_001, $this->balance());
        $this->getJson('/api/config')->assertJsonPath('withdrawal_identity_threshold', 50_000);
    }
}
