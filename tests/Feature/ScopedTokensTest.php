<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ScopedTokensTest extends TestCase
{
    use RefreshDatabase;

    public function test_token_lifecycle_requires_sudo_rejects_wildcards_and_hides_plaintext(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'password' => Hash::make('Secret!234'),
        ]);

        // Without sudo -> 403 sudo_required
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/me/tokens', [
                'name' => 'CI Token',
                'abilities' => ['profile:read'],
                'expires_at' => now()->addDays(30)->toIso8601String(),
            ])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'sudo_required');

        $this->actingAs($user)
            ->post('/sudo', ['password' => 'Secret!234'])
            ->assertRedirect();

        // Wildcard and excessive expiry rejected
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/me/tokens', [
                'name' => 'Wildcard',
                'abilities' => ['*'],
                'expires_at' => now()->addDays(30)->toIso8601String(),
            ])
            ->assertUnprocessable();

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/me/tokens', [
                'name' => 'Too Long',
                'abilities' => ['profile:read'],
                'expires_at' => now()->addDays(400)->toIso8601String(),
            ])
            ->assertUnprocessable();

        // Valid creation returns one-time plaintext token
        $createRes = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/me/tokens', [
                'name' => 'Tickets Writer',
                'abilities' => ['tickets:write', 'profile:read'],
                'expires_at' => now()->addDays(30)->toIso8601String(),
            ])
            ->assertCreated();

        $tokenId = $createRes->json('data.id');
        $plainText = $createRes->json('data.token');
        $this->assertNotEmpty($plainText);

        // Database stores hash only, never plaintext
        $row = DB::table('personal_access_tokens')->where('id', $tokenId)->first();
        $this->assertNotSame($plainText, $row->token);

        // Listing never returns plaintext
        $listRes = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/me/tokens')
            ->assertOk();
        $this->assertArrayNotHasKey('token', $listRes->json('data.0'));
    }

    public function test_bearer_ability_enforcement_last_used_expiry_revocation_and_admin_blocks(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin->value,
            'email_verified_at' => now(),
        ]);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $other = User::factory()->create(['email_verified_at' => now()]);

        $otherTicket = SupportTicket::query()->create([
            'user_id' => $other->id,
            'subject' => 'Private ticket',
            'status' => 'open',
            'priority' => 'normal',
        ]);

        // Token with tickets:write only (does NOT imply tickets:read!)
        $writeOnly = $user->createToken('Write Only', ['tickets:write'], now()->addDay());
        $this->withToken($writeOnly->plainTextToken)
            ->postJson('/api/v1/tickets', ['subject' => 'Via bearer', 'body' => 'Hello'])
            ->assertCreated();

        $this->withToken($writeOnly->plainTextToken)
            ->getJson('/api/v1/tickets')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'insufficient_scope');

        // last_used_at tracked
        $this->assertNotNull($writeOnly->accessToken->fresh()->last_used_at);

        // tickets:read enforces ownership (404 on other's ticket)
        $this->app['auth']->forgetGuards();
        $readOnly = $user->createToken('Read Only', ['tickets:read'], now()->addDay());
        $this->withToken($readOnly->plainTextToken)
            ->getJson("/api/v1/tickets/{$otherTicket->id}")
            ->assertNotFound();

        // Admin & security routes reject bearer tokens even for admin user
        $this->app['auth']->forgetGuards();
        $adminToken = $admin->createToken('Admin Bearer', ['profile:read'], now()->addDay());
        $this->withToken($adminToken->plainTextToken)
            ->getJson('/api/v1/admin/users')
            ->assertForbidden();
        $this->withToken($adminToken->plainTextToken)
            ->getJson('/api/v1/me/tokens')
            ->assertForbidden();

        // Expired token rejected with 401
        $this->app['auth']->forgetGuards();
        $expired = $user->createToken('Expired', ['profile:read'], now()->subMinute());
        $this->withToken($expired->plainTextToken)
            ->getJson('/api/v1/me')
            ->assertUnauthorized();

        // Revoked token rejected with 401
        $this->app['auth']->forgetGuards();
        $readOnly->accessToken->delete();
        $this->withToken($readOnly->plainTextToken)
            ->getJson('/api/v1/tickets')
            ->assertUnauthorized();
    }
}
