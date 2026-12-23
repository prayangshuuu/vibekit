<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReleaseSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_release_smoke_command_and_public_readiness_endpoints_succeed(): void
    {
        $this->artisan('release:smoke')->assertExitCode(0);

        $this->get('/up')->assertOk();
        $this->getJson('/api/v1/branding')->assertOk();
        $this->getJson('/api/v1/legal')->assertOk();
        $this->getJson('/api/v1/faq')->assertOk();
    }
}
