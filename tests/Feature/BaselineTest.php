<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BaselineTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_and_health_endpoints_return_ok(): void
    {
        $this->get('/')->assertOk();
        $this->get('/up')->assertOk();
    }

    public function test_incomplete_identity_and_dashboard_routes_are_inaccessible(): void
    {
        $this->get('/login')->assertNotFound();
        $this->get('/register')->assertNotFound();
        $this->get('/forgot-password')->assertNotFound();
        $this->get('/reset-password/sample-token')->assertNotFound();
        $this->get('/verify-email')->assertNotFound();
        $this->get('/settings/profile')->assertNotFound();
        $this->get('/dashboard')->assertNotFound();
    }

    public function test_database_seeder_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
        ]);
    }

    public function test_pgvector_extension_is_available_on_postgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('pgvector extension check applies to PostgreSQL.');
        }

        $result = DB::selectOne("SELECT extname FROM pg_extension WHERE extname = 'vector'");

        $this->assertNotNull($result);
        $this->assertSame('vector', $result->extname);
    }
}
