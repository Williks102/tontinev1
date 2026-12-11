<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AdminMfa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminMfaTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $u = User::factory()->create(['phone' => '+2250700000099']);
        $u->forceFill(['role' => 'admin', 'password_hash' => 'motdepasse1'])->save();

        return $u;
    }

    private function enrol(User $u): string
    {
        $secret = $this->actingAs($u, 'sanctum')->postJson('/api/admin/mfa/setup')->assertOk()->json('secret');
        $this->actingAs($u, 'sanctum')->postJson('/api/admin/mfa/enable', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertOk();

        return $secret;
    }

    public function test_setup_returns_a_key_and_enable_needs_a_valid_code(): void
    {
        $u = $this->admin();
        $res = $this->actingAs($u, 'sanctum')->postJson('/api/admin/mfa/setup')->assertOk();
        $this->assertStringStartsWith('otpauth://totp/', $res->json('otpauth_uri'));
        $this->assertNull($u->fresh()->totp_enabled_at);

        $this->actingAs($u, 'sanctum')->postJson('/api/admin/mfa/enable', ['code' => '000000'])->assertStatus(422);
        $this->assertNull($u->fresh()->totp_enabled_at);

        $this->actingAs($u, 'sanctum')->postJson('/api/admin/mfa/enable', ['code' => (new Google2FA)->getCurrentOtp($res->json('secret'))])->assertOk();
        $this->assertNotNull($u->fresh()->totp_enabled_at);
        $this->assertSame(1, AuditLog::query()->where('action', 'mfa.enable')->count());
    }

    public function test_the_secret_is_stored_encrypted_and_never_returned_by_the_api(): void
    {
        $u = $this->admin();
        $secret = $this->enrol($u);

        $raw = \DB::table('users')->where('id', $u->id)->value('totp_secret');
        $this->assertNotSame($secret, $raw);
        $this->actingAs($u, 'sanctum')->getJson('/api/auth/me')->assertOk()->assertJsonMissingPath('totp_secret')->assertJsonPath('mfa_enabled', true);
    }

    public function test_login_of_an_enrolled_admin_needs_a_code_and_a_code_works_only_once(): void
    {
        $u = $this->admin();
        $secret = $this->enrol($u);
        $creds = ['phone' => '+2250700000099', 'password' => 'motdepasse1'];

        $this->postJson('/api/auth/login', $creds)->assertStatus(422)->assertJsonPath('mfa_required', true);
        $this->postJson('/api/auth/login', $creds + ['otp_code' => '123456'])->assertStatus(401);
        $this->postJson('/api/auth/login', ['phone' => $creds['phone'], 'password' => 'faux', 'otp_code' => '123456'])->assertStatus(401); // mot de passe d'abord

        // Le code qui a servi à l'inscription est déjà consommé : un code rejoué est refusé
        $this->postJson('/api/auth/login', $creds + ['otp_code' => (new Google2FA)->getCurrentOtp($secret)])->assertStatus(401);

        // Un code d'un pas plus tard est accepté, puis refusé s'il est rejoué
        $next = (new Google2FA)->oathTotp($secret, (new Google2FA)->getTimestamp() + 1);
        $this->postJson('/api/auth/login', $creds + ['otp_code' => $next])->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/api/auth/login', $creds + ['otp_code' => $next])->assertStatus(401);
    }

    public function test_a_regular_user_and_an_admin_without_mfa_log_in_without_a_code(): void
    {
        User::factory()->create(['phone' => '+2250700000088'])->forceFill(['password_hash' => 'motdepasse1'])->save();
        $this->admin();

        $this->postJson('/api/auth/login', ['phone' => '+2250700000088', 'password' => 'motdepasse1'])->assertOk();
        $this->postJson('/api/auth/login', ['phone' => '+2250700000099', 'password' => 'motdepasse1'])->assertOk();
    }

    public function test_when_required_an_admin_without_mfa_can_only_enrol(): void
    {
        config(['tontine.admin_mfa_required' => true]);
        $u = $this->admin();

        $this->actingAs($u, 'sanctum')->getJson('/api/admin/stats')->assertStatus(403)->assertJsonPath('mfa_setup_required', true);
        $this->actingAs($u, 'sanctum')->getJson('/api/admin/mfa')->assertOk()->assertJson(['enabled' => false, 'required' => true]);

        $this->enrol($u);
        $this->actingAs($u, 'sanctum')->getJson('/api/admin/stats')->assertOk();
    }

    public function test_disable_needs_password_and_code_and_is_refused_when_mfa_is_required(): void
    {
        $u = $this->admin();
        $secret = $this->enrol($u);
        $google = new Google2FA;
        $next = fn (int $n) => $google->oathTotp($secret, $google->getTimestamp() + $n);

        $this->actingAs($u, 'sanctum')->postJson('/api/admin/mfa/disable', ['password' => 'faux', 'code' => $next(1)])->assertStatus(422);
        $this->assertNotNull($u->fresh()->totp_enabled_at);

        config(['tontine.admin_mfa_required' => true]);
        $this->actingAs($u, 'sanctum')->postJson('/api/admin/mfa/disable', ['password' => 'motdepasse1', 'code' => $next(1)])->assertStatus(403);

        config(['tontine.admin_mfa_required' => false]);
        $this->actingAs($u, 'sanctum')->postJson('/api/admin/mfa/disable', ['password' => 'motdepasse1', 'code' => $next(1)])->assertOk();
        $this->assertNull($u->fresh()->totp_enabled_at);
        $this->assertNull($u->fresh()->totp_secret);
    }

    public function test_mfa_routes_are_closed_to_regular_users_and_setup_is_refused_once_active(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum')->postJson('/api/admin/mfa/setup')->assertStatus(403);

        $u = $this->admin();
        $this->enrol($u);
        $this->actingAs($u, 'sanctum')->postJson('/api/admin/mfa/setup')->assertStatus(409);
    }

    public function test_the_reset_command_clears_mfa_and_sessions(): void
    {
        $u = $this->admin();
        $this->enrol($u);
        $u->createToken('mobile');

        $this->artisan('admin:reset-mfa', ['phone' => '0700000099'])->assertSuccessful();
        $this->assertNull($u->fresh()->totp_enabled_at);
        $this->assertSame(0, $u->tokens()->count());
        $this->artisan('admin:reset-mfa', ['phone' => '0711111111'])->assertFailed();
    }
}
