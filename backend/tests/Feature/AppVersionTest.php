<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_config_is_public_and_empty_by_default(): void
    {
        $this->getJson('/api/config')->assertOk()->assertJson(['min_version' => null, 'store_url' => null]);
    }

    public function test_config_exposes_the_minimum_version_and_store_link(): void
    {
        config(['tontine.min_app_version' => '1.2.0', 'tontine.app_store_url' => 'https://example.com/app']);
        $this->getJson('/api/config')->assertOk()->assertJson(['min_version' => '1.2.0', 'store_url' => 'https://example.com/app']);
    }

    public function test_an_old_version_is_refused_with_426_and_a_current_one_passes(): void
    {
        config(['tontine.min_app_version' => '1.2.0']);
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->withHeaders(['X-App-Version' => '1.1.9'])->getJson('/api/wallet')->assertStatus(426)->assertJson(['min_version' => '1.2.0']);
        $this->actingAs($user, 'sanctum')->withHeaders(['X-App-Version' => '1.2.0'])->getJson('/api/wallet')->assertOk();
        $this->actingAs($user, 'sanctum')->withHeaders(['X-App-Version' => '1.10.0'])->getJson('/api/wallet')->assertOk(); // comparaison numérique, pas alphabétique
    }

    public function test_no_requirement_when_min_version_is_unset_and_webhooks_are_never_blocked(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum')->withHeaders(['X-App-Version' => '0.0.1'])->getJson('/api/wallet')->assertOk();

        config(['tontine.min_app_version' => '9.0.0']);
        $this->withHeaders(['X-App-Version' => '0.0.1'])->getJson('/api/config')->assertOk();
        $this->withHeaders(['X-App-Version' => '0.0.1'])->postJson('/api/webhooks/feexpay', [])->assertStatus(401); // refusé pour la signature, pas pour la version
    }
}
