<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_responds(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_protected_route_requires_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }
}
