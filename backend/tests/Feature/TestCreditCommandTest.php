<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestCreditCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_credits_a_test_account_outside_production(): void
    {
        $user = User::factory()->create(['phone' => '+2250707000009']);

        $this->artisan('tontine:test-credit', ['phone' => '0707000009', 'amount' => 5000])->assertSuccessful();

        $this->assertSame(5000, $user->fresh()->balance);
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $user = User::factory()->create(['phone' => '+2250707000009']);
        $this->app['env'] = 'production';

        $this->artisan('tontine:test-credit', ['phone' => '0707000009', 'amount' => 5000])->assertFailed();

        $this->assertSame(0, $user->fresh()->balance);
    }
}
