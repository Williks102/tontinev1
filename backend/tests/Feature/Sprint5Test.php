<?php

namespace Tests\Feature;

use App\Contracts\SmsGateway;
use App\Models\AuditLog;
use App\Models\Deposit;
use App\Models\IdentityVerification;
use App\Models\Referral;
use App\Models\SupportMessage;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\DepositService;
use App\Services\PushNotifier;
use App\Services\ReferralService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Sprint5Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        config([
            'tontine.payment_providers' => ['feexpay'],
            'services.feexpay.api_key' => 'k', 'services.feexpay.shop_id' => 's', 'services.feexpay.base_url' => 'https://api-v2.feexpay.me',
            'services.cloudinary.cloud_name' => 'demo', 'services.cloudinary.api_key' => 'ck', 'services.cloudinary.api_secret' => 'cs',
        ]);
    }

    private function as(User $u)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($u);
    }

    private function setting(string $key, int $value): void
    {
        $this->as($this->admin)->putJson('/api/admin/settings', ['settings' => [$key => $value]])->assertOk();
    }

    private function bonuses(int $referrer = 1_500, int $referee = 500, int $min = 1_000): void
    {
        $this->as($this->admin)->putJson('/api/admin/settings', ['settings' => [
            'referral.referrer_bonus' => $referrer, 'referral.referee_bonus' => $referee, 'referral.min_first_deposit' => $min,
        ]])->assertOk();
    }

    private function register(?string $code = null): User
    {
        $this->app['auth']->forgetGuards();
        $phone = '+22505'.fake()->unique()->numerify('########');
        $id = $this->postJson('/api/auth/register', array_filter([
            'full_name' => 'Awa Koné', 'phone' => $phone, 'password' => 'motdepasse-solide1', 'password_confirmation' => 'motdepasse-solide1', 'referral_code' => $code,
        ]))->assertCreated()->json('user.id');

        return User::findOrFail($id);
    }

    /** Une vraie recharge confirmée par le prestataire. */
    private function deposit(User $user, int $amount): string
    {
        $d = new Deposit;
        $d->forceFill(['user_id' => $user->id, 'provider' => 'feexpay', 'provider_reference' => 'ref-'.uniqid(), 'amount' => $amount, 'network' => 'mtn_ci', 'phone' => '+2250707070707', 'status' => Deposit::PENDING])->save();
        Http::fake(["api-v2.feexpay.me/api/transactions/public/single/status/{$d->provider_reference}" => Http::response(['status' => 'SUCCESSFUL', 'amount' => $amount])]);

        return app(DepositService::class)->reconcile($d);
    }

    private function balance(User $u): int
    {
        return $u->fresh()->balance;
    }

    // ================= Paramètres =================

    public function test_only_an_admin_can_read_or_change_settings(): void
    {
        $this->as(User::factory()->create())->getJson('/api/admin/settings')->assertForbidden();
        $this->as(User::factory()->create())->putJson('/api/admin/settings', ['settings' => ['referral.referrer_bonus' => 99_000]])->assertForbidden();
        $this->assertSame(0, app(SettingsService::class)->get('referral.referrer_bonus'));
    }

    public function test_settings_have_safe_defaults_and_are_audited(): void
    {
        $s = app(SettingsService::class);
        $this->assertSame(0, $s->get('referral.referrer_bonus'));
        $this->setting('referral.referrer_bonus', 1_500);
        $this->assertSame(1_500, $s->get('referral.referrer_bonus'));

        $log = AuditLog::query()->where('action', 'setting.update')->firstOrFail();
        $this->assertEquals(['key' => 'referral.referrer_bonus', 'old' => 0, 'new' => 1_500], $log->meta);
        $this->setting('referral.referrer_bonus', 1_500); // inchangé : pas de nouvelle ligne d'audit
        $this->assertSame(1, AuditLog::query()->where('action', 'setting.update')->count());
    }

    public function test_out_of_range_unknown_or_invalid_settings_are_refused_all_or_nothing(): void
    {
        $this->as($this->admin)->putJson('/api/admin/settings', ['settings' => ['referral.referrer_bonus' => 100_001]])->assertStatus(422);
        $this->as($this->admin)->putJson('/api/admin/settings', ['settings' => ['referral.referrer_bonus' => -5]])->assertStatus(422);
        $this->as($this->admin)->putJson('/api/admin/settings', ['settings' => ['evil.key' => 1]])->assertStatus(422);
        $this->as($this->admin)->putJson('/api/admin/settings', ['settings' => ['referral.referrer_bonus' => 1_000, 'referral.referee_bonus' => 999_999]])->assertStatus(422);
        $this->assertSame(0, app(SettingsService::class)->get('referral.referrer_bonus')); // rien d'enregistré
        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_settings_list_exposes_labels_bounds_and_current_values(): void
    {
        $this->bonuses(2_500, 1_500);
        $rows = collect($this->as($this->admin)->getJson('/api/admin/settings')->assertOk()->json());
        $this->assertSame(2_500, $rows->firstWhere('key', 'referral.referrer_bonus')['value']);
        $this->assertSame(1_500, $rows->firstWhere('key', 'referral.referee_bonus')['value']);
        $this->assertSame(100_000, $rows->firstWhere('key', 'referral.referrer_bonus')['max']);
    }

    // ================= Parrainage =================

    public function test_registering_with_a_code_links_the_referral_without_any_bonus(): void
    {
        $this->bonuses();
        $referrer = User::factory()->create();
        $referee = $this->register($referrer->referral_code);

        $this->assertSame($referrer->id, $referee->referred_by);
        $this->assertSame('pending', Referral::query()->where('referee_id', $referee->id)->firstOrFail()->status);
        $this->assertSame(0, $this->balance($referrer));
        $this->assertSame(0, $this->balance($referee)); // créer un compte ne rapporte rien
    }

    public function test_the_first_real_deposit_pays_both_bonuses_exactly_once(): void
    {
        $this->bonuses(1_500, 500, 1_000);
        $referrer = User::factory()->create();
        $referee = $this->register($referrer->referral_code);

        $this->assertSame(DepositService::RESULT_CREDITED, $this->deposit($referee, 5_000));
        $this->assertSame(1_500, $this->balance($referrer));
        $this->assertSame(5_500, $this->balance($referee));

        $this->deposit($referee, 5_000); // seconde recharge : plus de bonus
        $this->assertSame(1_500, $this->balance($referrer));
        $this->assertSame(10_500, $this->balance($referee));
        $r = Referral::query()->firstOrFail();
        $this->assertSame('rewarded', $r->status);
        $this->assertSame([1_500, 500], [$r->referrer_bonus, $r->referee_bonus]);
    }

    public function test_a_replayed_referral_cannot_pay_twice_even_through_the_service(): void
    {
        $this->bonuses();
        $referrer = User::factory()->create();
        $referee = $this->register($referrer->referral_code);
        $this->deposit($referee, 5_000);

        DB::transaction(fn () => app(ReferralService::class)->onDeposit($referee->id, 5_000));
        $this->assertSame(1_500, $this->balance($referrer));
        $this->assertSame(2, WalletTransaction::query()->where('type', 'referral_bonus')->count());
    }

    public function test_a_deposit_below_the_minimum_does_not_trigger_the_bonus(): void
    {
        $this->bonuses(1_500, 500, 5_000);
        $referrer = User::factory()->create();
        $referee = $this->register($referrer->referral_code);

        $this->deposit($referee, 1_000);
        $this->assertSame(0, $this->balance($referrer));
        $this->assertSame('pending', Referral::query()->firstOrFail()->status);

        $this->deposit($referee, 5_000); // une recharge suffisante déclenche le bonus
        $this->assertSame(1_500, $this->balance($referrer));
    }

    public function test_with_the_default_zero_scale_nothing_is_paid_and_it_does_not_reopen_later(): void
    {
        $referrer = User::factory()->create();
        $referee = $this->register($referrer->referral_code);
        $this->deposit($referee, 5_000);
        $this->assertSame(0, WalletTransaction::query()->where('type', 'referral_bonus')->count());
        $this->assertSame('skipped', Referral::query()->firstOrFail()->status);

        $this->bonuses(); // l'admin fixe un barème APRÈS coup : l'ancien filleul n'est pas récompensé rétroactivement
        $this->deposit($referee, 5_000);
        $this->assertSame(0, $this->balance($referrer));
    }

    public function test_the_per_referrer_cap_is_enforced(): void
    {
        $this->bonuses();
        $this->setting('referral.max_rewards_per_referrer', 1);
        $referrer = User::factory()->create();
        $a = $this->register($referrer->referral_code);
        $b = $this->register($referrer->referral_code);

        $this->deposit($a, 5_000);
        $this->deposit($b, 5_000);
        $this->assertSame(1_500, $this->balance($referrer)); // un seul récompensé
        $this->assertSame(['rewarded', 'skipped'], Referral::query()->pluck('status')->sort()->values()->all());
    }

    public function test_a_banned_referrer_earns_nothing(): void
    {
        $this->bonuses();
        $referrer = User::factory()->create();
        $referee = $this->register($referrer->referral_code);
        $referrer->forceFill(['is_banned' => true])->save();

        $this->deposit($referee, 5_000);
        $this->assertSame(0, $this->balance($referrer));
        $this->assertSame(5_000, $this->balance($referee));
    }

    public function test_an_unknown_code_is_refused_and_a_user_cannot_refer_themselves(): void
    {
        $this->postJson('/api/auth/register', ['full_name' => 'Awa Koné', 'phone' => '+2250505050505', 'password' => 'motdepasse-solide1', 'password_confirmation' => 'motdepasse-solide1', 'referral_code' => 'NOPE1234'])->assertStatus(422);
        $u = User::factory()->create();
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('referrals')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'referrer_id' => $u->id, 'referee_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_referral_overview_shows_rules_and_first_names_only(): void
    {
        $this->bonuses(1_500, 500);
        $referrer = User::factory()->create();
        $referee = $this->register($referrer->referral_code);
        $this->deposit($referee, 5_000);
        $this->register($referrer->referral_code);

        $json = $this->as($referrer)->getJson('/api/referral')->assertOk()
            ->assertJsonPath('code', $referrer->referral_code)->assertJsonPath('rules.referrer_bonus', 1_500)
            ->assertJsonPath('total_referred', 2)->assertJsonPath('total_rewarded', 1)->assertJsonPath('total_earned', 1_500);
        $this->assertSame('Awa', $json->json('referrals.0.name'));
        $this->assertStringNotContainsString($referee->phone, $json->getContent());
        $this->assertStringNotContainsString('Koné', $json->getContent());
    }

    // ================= OTP =================

    private function fakeSms(): object
    {
        $sms = new class implements SmsGateway
        {
            public array $sent = [];

            public function send(string $phone, string $message): void
            {
                $this->sent[] = [$phone, $message];
            }

            public function lastCode(): string
            {
                preg_match('/(\d{6})/', end($this->sent)[1], $m);

                return $m[1];
            }
        };
        $this->app->instance(SmsGateway::class, $sms);

        return $sms;
    }

    public function test_otp_without_a_sms_provider_is_unavailable_and_never_pretends(): void
    {
        $u = User::factory()->create();
        $this->as($u)->postJson('/api/otp/request')->assertStatus(503);
        $this->assertNull($u->fresh()->phone_verified_at);
    }

    public function test_otp_flow_verifies_the_phone_and_stores_no_clear_code(): void
    {
        $sms = $this->fakeSms();
        $u = User::factory()->create();
        $this->as($u)->postJson('/api/otp/request')->assertOk();
        $this->assertSame($u->phone, $sms->sent[0][0]);
        $this->assertSame(0, DB::table('otp_codes')->where('code_hash', $sms->lastCode())->count());

        $this->as($u)->postJson('/api/otp/verify', ['code' => $sms->lastCode()])->assertOk();
        $this->assertNotNull($u->fresh()->phone_verified_at);
        $this->as($u->refresh())->postJson('/api/otp/request')->assertStatus(409);
    }

    public function test_otp_wrong_codes_are_counted_and_the_code_is_burned_after_the_limit(): void
    {
        $sms = $this->fakeSms();
        $u = User::factory()->create();
        $this->as($u)->postJson('/api/otp/request')->assertOk();
        $good = $sms->lastCode();
        $bad = $good === '000000' ? '111111' : '000000';

        foreach (range(1, 5) as $_) {
            $this->as($u)->postJson('/api/otp/verify', ['code' => $bad])->assertStatus(422)->assertJsonPath('message', 'Code incorrect.');
        }
        // Les essais se sont bien décomptés malgré les échecs : le bon code est désormais refusé
        $this->as($u)->postJson('/api/otp/verify', ['code' => $good])->assertStatus(422);
        $this->assertNull($u->fresh()->phone_verified_at);
    }

    public function test_otp_expires_and_resend_is_rate_limited_and_old_codes_die(): void
    {
        $sms = $this->fakeSms();
        $u = User::factory()->create();
        $this->as($u)->postJson('/api/otp/request')->assertOk();
        $old = $sms->lastCode();
        $this->as($u)->postJson('/api/otp/request')->assertStatus(429); // trop tôt

        $this->travel(61)->seconds();
        $this->as($u)->postJson('/api/otp/request')->assertOk();
        $new = $sms->lastCode();
        if ($old !== $new) {
            $this->as($u)->postJson('/api/otp/verify', ['code' => $old])->assertStatus(422); // l'ancien code est brûlé
        }

        $this->travel(6)->minutes();
        $this->as($u)->postJson('/api/otp/verify', ['code' => $new])->assertStatus(422); // expiré
        $this->assertNull($u->fresh()->phone_verified_at);
    }

    public function test_money_operations_require_a_verified_phone_only_when_otp_is_required(): void
    {
        $u = User::factory()->create();
        $this->as($u)->postJson('/api/withdrawals', ['amount' => 5_000, 'network' => 'mtn_ci', 'phone' => '0707070707', 'password' => 'password'])->assertStatus(422); // pas bloqué : solde insuffisant

        config(['tontine.otp.required' => true]);
        $this->as($u)->postJson('/api/withdrawals', ['amount' => 5_000, 'network' => 'mtn_ci', 'phone' => '0707070707', 'password' => 'password'])->assertForbidden()->assertJsonPath('code', 'PHONE_NOT_VERIFIED');
        $this->as($u)->postJson('/api/wallet/deposits', ['amount' => 5_000, 'provider' => 'feexpay', 'network' => 'mtn_ci', 'phone' => '0707070707', 'password' => 'password'])->assertForbidden();

        $u->forceFill(['phone_verified_at' => now()])->save();
        $this->as($u)->postJson('/api/withdrawals', ['amount' => 5_000, 'network' => 'mtn_ci', 'phone' => '0707070707', 'password' => 'password'])->assertStatus(422);
    }

    // ================= Identité =================

    private function submitIdentity(User $u, ?string $doc = null, ?string $selfie = null)
    {
        return $this->as($u)->postJson('/api/identity', [
            'document_id' => $doc ?? "tontine/ids/{$u->id}/doc1", 'selfie_id' => $selfie ?? "tontine/ids/{$u->id}/selfie1",
        ]);
    }

    public function test_identity_upload_is_signed_into_a_private_folder_of_the_user(): void
    {
        $u = User::factory()->create();
        $sig = $this->as($u)->postJson('/api/identity/signature')->assertOk()->json();
        $this->assertSame("tontine/ids/{$u->id}", $sig['folder']);
        $this->assertSame('authenticated', $sig['type']);
        $this->assertSame('jpg,jpeg,png,webp', $sig['allowed_formats']);
        $this->assertSame(sha1("allowed_formats=jpg,jpeg,png,webp&folder=tontine/ids/{$u->id}&timestamp={$sig['timestamp']}&type=authenticatedcs"), $sig['signature']);
        $this->assertArrayNotHasKey('api_secret', $sig);

        config(['services.cloudinary.api_secret' => null]);
        $this->as($u)->postJson('/api/identity/signature')->assertStatus(503);
    }

    public function test_identity_submission_rejects_photos_outside_the_users_folder(): void
    {
        $u = User::factory()->create();
        $other = User::factory()->create();
        $this->submitIdentity($u, "tontine/ids/{$other->id}/doc1")->assertStatus(422);
        $this->submitIdentity($u, 'tontine/ids/../etc/passwd')->assertStatus(422);
        $this->submitIdentity($u, 'https://evil.example/x.jpg')->assertStatus(422);
        $this->submitIdentity($u, "tontine/ids/{$u->id}/same", "tontine/ids/{$u->id}/same")->assertStatus(422);
        $this->assertSame('none', $u->fresh()->identity_status);
    }

    public function test_identity_submission_then_approval_marks_the_user_verified(): void
    {
        Http::fake(['api.cloudinary.com/*' => Http::response(['result' => 'ok'])]);
        $u = User::factory()->create();
        $this->submitIdentity($u)->assertCreated();
        $this->assertSame('pending', $u->fresh()->identity_status);
        $this->submitIdentity($u)->assertStatus(409); // une seule demande à la fois

        $list = $this->as($this->admin)->getJson('/api/admin/identity')->assertOk()->json();
        $this->assertCount(1, $list);
        $this->assertStringStartsWith('https://res.cloudinary.com/demo/image/authenticated/s--', $list[0]['document_url']);

        $id = $list[0]['id'];
        $this->as($this->admin)->postJson("/api/admin/identity/{$id}/approve")->assertOk()->assertJsonPath('status', 'approved');
        $this->as($this->admin)->postJson("/api/admin/identity/{$id}/approve")->assertStatus(409);
        $this->assertSame('verified', $u->fresh()->identity_status);
        $this->submitIdentity($u)->assertStatus(409);
        $this->assertSame(1, AuditLog::query()->where('action', 'identity.approve')->count());
        Http::assertSentCount(2); // les deux photos sont supprimées chez Cloudinary après décision
    }

    public function test_a_rejected_identity_can_be_resubmitted(): void
    {
        Http::fake(['api.cloudinary.com/*' => Http::response(['result' => 'ok'])]);
        $u = User::factory()->create();
        $this->submitIdentity($u)->assertCreated();
        $id = IdentityVerification::query()->firstOrFail()->id;

        $this->as($this->admin)->postJson("/api/admin/identity/{$id}/reject")->assertStatus(422); // motif requis
        $this->as($this->admin)->postJson("/api/admin/identity/{$id}/reject", ['reason' => 'Photo floue'])->assertOk();
        $this->assertSame('rejected', $u->fresh()->identity_status);
        $this->submitIdentity($u, "tontine/ids/{$u->id}/doc2", "tontine/ids/{$u->id}/selfie2")->assertCreated();
    }

    public function test_only_an_admin_reviews_identity_and_never_their_own(): void
    {
        $u = User::factory()->create();
        $this->submitIdentity($u)->assertCreated();
        $id = IdentityVerification::query()->firstOrFail()->id;
        $this->as($u)->postJson("/api/admin/identity/{$id}/approve")->assertForbidden();
        $this->as($u)->getJson('/api/admin/identity')->assertForbidden();

        $this->admin->forceFill(['identity_status' => 'none'])->save();
        $this->submitIdentity($this->admin)->assertCreated();
        $own = IdentityVerification::query()->where('user_id', $this->admin->id)->firstOrFail()->id;
        $this->as($this->admin)->postJson("/api/admin/identity/{$own}/approve")->assertStatus(403);
        $this->assertSame('pending', $this->admin->fresh()->identity_status);
    }

    public function test_withdrawals_require_a_verified_identity_only_when_configured(): void
    {
        $u = User::factory()->create();
        config(['tontine.identity.required_for_withdrawal' => true]);
        $this->as($u)->postJson('/api/withdrawals', ['amount' => 50_001, 'network' => 'mtn_ci', 'phone' => '0707070707', 'password' => 'password'])->assertForbidden()->assertJsonPath('code', 'IDENTITY_NOT_VERIFIED');
        $this->as($u)->postJson('/api/withdrawals', ['amount' => 50_000, 'network' => 'mtn_ci', 'phone' => '0707070707', 'password' => 'password'])->assertStatus(422); // à 50 000 pile : pas de vérification d'identité (solde insuffisant)
        $u->forceFill(['identity_status' => 'verified'])->save();
        $this->as($u)->postJson('/api/withdrawals', ['amount' => 50_001, 'network' => 'mtn_ci', 'phone' => '0707070707', 'password' => 'password'])->assertStatus(422); // passe la barrière, solde insuffisant
    }

    // ================= Support =================

    public function test_admin_unread_badge_counts_unread_client_messages_per_conversation(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->as($this->admin)->getJson('/api/admin/support/unread')->assertOk()->assertExactJson(['messages' => 0, 'conversations' => 0]);

        $this->as($a)->postJson('/api/support', ['content' => 'Bonjour'])->assertCreated();
        $this->as($a)->postJson('/api/support', ['content' => 'Toujours là ?'])->assertCreated();
        $this->as($b)->postJson('/api/support', ['content' => 'Aide'])->assertCreated();
        $this->as($this->admin)->getJson('/api/admin/support/unread')->assertOk()->assertExactJson(['messages' => 3, 'conversations' => 2]);

        $this->as($this->admin)->postJson("/api/admin/support/{$a->id}", ['content' => 'Réponse'])->assertCreated(); // répondre ne lit pas
        $this->as($this->admin)->getJson("/api/admin/support/{$a->id}")->assertOk();                                  // ouvrir la conversation la lit
        $this->as($this->admin)->getJson('/api/admin/support/unread')->assertExactJson(['messages' => 1, 'conversations' => 1]);

        $this->as($a)->getJson('/api/admin/support/unread')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/admin/support/unread')->assertUnauthorized();
    }

    public function test_admins_are_notified_once_per_waiting_conversation(): void
    {
        User::factory()->admin()->create(); // second administrateur
        $u = User::factory()->create(['full_name' => 'Awa Koné']);

        $this->mock(PushNotifier::class, fn ($m) => $m->shouldReceive('dispatchTo')->twice()
            ->withArgs(fn ($id, $title, $body, $data) => $title === 'Nouveau message client' && str_contains($body, 'Awa Koné') && $data === ['admin_support' => '1']));

        $this->as($u)->postJson('/api/support', ['content' => 'Premier message'])->assertCreated();
        $this->as($u)->postJson('/api/support', ['content' => 'Deuxième, pas de nouvelle alerte'])->assertCreated();
    }

    public function test_support_conversation_between_user_and_admin(): void
    {
        $u = User::factory()->create();
        $this->as($u)->postJson('/api/support', ['content' => '  Bonjour, mon retrait ?  '])->assertCreated();
        $this->as($u)->postJson('/api/support', ['content' => '   '])->assertStatus(422);
        $this->as($u)->postJson('/api/support', ['content' => str_repeat('a', 1001)])->assertStatus(422);

        $threads = $this->as($this->admin)->getJson('/api/admin/support')->assertOk()->json();
        $this->assertSame([$u->id, 1], [$threads[0]['user_id'], $threads[0]['unread']]);

        $this->as($this->admin)->postJson("/api/admin/support/{$u->id}", ['content' => 'Il est en cours de traitement.'])->assertCreated();
        $this->assertSame(1, $this->as($this->admin)->getJson('/api/admin/support')->json('0.unread')); // répondre ne marque pas comme lu : il faut ouvrir la conversation
        $this->as($this->admin)->getJson("/api/admin/support/{$u->id}")->assertOk();
        $this->assertSame(0, $this->as($this->admin)->getJson('/api/admin/support')->json('0.unread'));

        $this->as($u)->getJson('/api/support/unread')->assertJsonPath('unread', 1);
        $msgs = $this->as($u)->getJson('/api/support')->assertOk()->json();
        $this->assertSame([false, true], array_column($msgs, 'from_admin'));
        $this->assertSame('Bonjour, mon retrait ?', $msgs[0]['content']);
        $this->as($u)->getJson('/api/support/unread')->assertJsonPath('unread', 0);
    }

    public function test_a_user_only_sees_their_own_thread_and_cannot_use_the_admin_support(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->as($a)->postJson('/api/support', ['content' => 'secret de A'])->assertCreated();

        $this->assertStringNotContainsString('secret de A', $this->as($b)->getJson('/api/support')->getContent());
        $this->as($b)->getJson("/api/admin/support/{$a->id}")->assertForbidden();
        $this->as($b)->postJson("/api/admin/support/{$a->id}", ['content' => 'x'])->assertForbidden();
        $this->assertSame(1, SupportMessage::query()->count());
    }
}
