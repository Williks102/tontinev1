<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Marie Kouassi',
            'phone' => '07 07 00 00 01',
            'password' => 'motdepasse1',
        ], $overrides);
    }

    public function test_register_creates_a_user_with_normalized_phone_and_returns_a_token(): void
    {
        $response = $this->postJson('/api/auth/register', $this->payload())->assertCreated();

        $response->assertJsonPath('user.phone', '+2250707000001')
            ->assertJsonPath('user.balance', 0)
            ->assertJsonPath('user.role', 'user')
            ->assertJsonStructure(['token', 'user' => ['id', 'referral_code']]);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $response->json('user.referral_code'));
        $response->assertJsonMissingPath('user.password_hash');
    }

    public function test_register_cannot_set_role_or_balance(): void
    {
        $response = $this->postJson('/api/auth/register', $this->payload(['role' => 'admin', 'balance' => 1000000, 'is_banned' => false]))->assertCreated();

        $this->assertSame('user', $response->json('user.role'));
        $this->assertSame(0, $response->json('user.balance'));
    }

    public function test_register_rejects_duplicate_phone_in_any_format(): void
    {
        $this->postJson('/api/auth/register', $this->payload())->assertCreated();

        $this->postJson('/api/auth/register', $this->payload(['phone' => '+225 07 07 00 00 01']))
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_register_validates_input(): void
    {
        $this->postJson('/api/auth/register', $this->payload(['phone' => '12345']))->assertJsonValidationErrors('phone');
        $this->postJson('/api/auth/register', $this->payload(['password' => 'court']))->assertJsonValidationErrors('password');
        $this->postJson('/api/auth/register', $this->payload(['password' => 'lettresseulement']))->assertJsonValidationErrors('password');
        $this->postJson('/api/auth/register', $this->payload(['full_name' => '']))->assertJsonValidationErrors('full_name');
        $this->postJson('/api/auth/register', $this->payload(['referral_code' => 'INCONNU1']))->assertJsonValidationErrors('referral_code');
    }

    public function test_register_links_the_referrer_from_a_referral_code(): void
    {
        $referrer = User::factory()->create(['referral_code' => 'ABCD2345']);

        $response = $this->postJson('/api/auth/register', $this->payload(['referral_code' => 'abcd2345']))->assertCreated();

        $this->assertSame($referrer->id, User::find($response->json('user.id'))->referred_by);
    }

    public function test_login_returns_a_token_that_opens_protected_routes(): void
    {
        $this->postJson('/api/auth/register', $this->payload())->assertCreated();

        $token = $this->postJson('/api/auth/login', ['phone' => '0707000001', 'password' => 'motdepasse1'])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('phone', '+2250707000001');
    }

    public function test_login_gives_the_same_error_for_unknown_phone_and_wrong_password(): void
    {
        $this->postJson('/api/auth/register', $this->payload())->assertCreated();

        $wrong = $this->postJson('/api/auth/login', ['phone' => '0707000001', 'password' => 'mauvais-mdp'])->assertUnauthorized();
        $unknown = $this->postJson('/api/auth/login', ['phone' => '0799999999', 'password' => 'motdepasse1'])->assertUnauthorized();

        $this->assertSame($wrong->json('message'), $unknown->json('message'));
    }

    public function test_banned_user_cannot_log_in_and_loses_existing_tokens(): void
    {
        $user = User::factory()->create(['phone' => '+2250707000002']);
        $token = $user->createToken('mobile')->plainTextToken;
        $this->withToken($token)->getJson('/api/auth/me')->assertOk();

        $user->forceFill(['is_banned' => true])->save();
        // Dans un test, l'application garde l'utilisateur authentifié en mémoire d'une requête à l'autre
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/auth/login', ['phone' => '0707000002', 'password' => 'password'])->assertForbidden();
        $this->withToken($token)->getJson('/api/auth/me')->assertForbidden();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_logout_revokes_the_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/login', ['phone' => '0707000003', 'password' => 'x'])->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', ['phone' => '0707000003', 'password' => 'x'])->assertStatus(429);
    }
}
