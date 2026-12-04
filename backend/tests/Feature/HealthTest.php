<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_responds(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_root_url_answers_without_any_view_or_asset(): void
    {
        $this->get('/')->assertOk()->assertJsonPath('status', 'ok');
    }

    public function test_protected_route_requires_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }
}
