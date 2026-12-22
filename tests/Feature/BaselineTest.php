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

    public function test_incomplete_profile_settings_and_unauthenticated_dashboard_are_inaccessible(): void
    {
        $this->get('/settings/profile')->assertNotFound();
        $this->get('/dashboard')->assertRedirect('/login');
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
