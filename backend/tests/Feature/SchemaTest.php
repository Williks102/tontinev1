<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_ids_are_uuids_and_balance_starts_at_zero(): void
    {
        $user = User::factory()->create();

        $this->assertTrue(\Illuminate\Support\Str::isUuid($user->id));
        $this->assertSame(0, $user->fresh()->balance);
    }

    public function test_balance_can_never_be_negative(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('users')->where('id', $user->id)->update(['balance' => DB::raw('balance - 1')]);
    }

    public function test_phone_is_unique(): void
    {
        User::factory()->create(['phone' => '+2250101010101']);

        $this->expectException(QueryException::class);
        User::factory()->create(['phone' => '+2250101010101']);
    }

    public function test_sensitive_fields_are_not_mass_assignable(): void
    {
        $user = new User;
        $user->fill(['full_name' => 'Test', 'role' => 'admin', 'balance' => 1_000_000, 'is_banned' => true]);

        $this->assertNull($user->role);
        $this->assertNull($user->balance);
    }

    public function test_password_hash_is_never_serialized(): void
    {
        $user = User::factory()->create();

        $this->assertArrayNotHasKey('password_hash', $user->toArray());
    }

    public function test_token_table_supports_uuid_owners(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('id', $user->id);
    }
}
