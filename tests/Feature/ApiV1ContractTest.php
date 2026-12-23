<?php

namespace Tests\Feature;

use App\Models\SupportTicket;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Services\SudoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ApiV1ContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_branding_returns_defaults_with_request_id(): void
    {
        $response = $this->getJson('/api/v1/branding');

        $response->assertOk()
            ->assertHeader('X-Request-Id')
            ->assertJsonStructure([
                'data' => [
                    'name',
                    'tagline',
                    'theme' => ['primary_color', 'accent_color'],
                    'logos' => ['light_url', 'dark_url'],
                    'favicon_url',
                    'announcement',
                ],
            ]);
    }

    public function test_unauthenticated_api_request_returns_standard_error_envelope(): void
    {
        $response = $this->getJson('/api/v1/me', [
            'X-Request-Id' => 'req-test-401',
        ]);

        $response->assertStatus(401)
            ->assertHeader('X-Request-Id', 'req-test-401')
            ->assertJson([
                'error' => [
                    'code' => 'unauthenticated',
                    'request_id' => 'req-test-401',
                ],
            ]);
    }

    public function test_bearer_token_and_session_work_independently_but_conflict_when_combined(): void
    {
        $user = User::factory()->create();
        $plainTextToken = $user->createToken('test-token', ['profile:read'])->plainTextToken;

        // Bearer only -> 200
        $this->withHeader('Authorization', 'Bearer '.$plainTextToken)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);

        // Session only -> 200
        $this->flushHeaders()
            ->actingAs($user, 'web')
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);

        // Both session + bearer -> 400 ambiguous_authentication
        $this->actingAs($user, 'web')
            ->withHeader('Authorization', 'Bearer '.$plainTextToken)
            ->getJson('/api/v1/me')
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'ambiguous_authentication');
    }

    public function test_invalid_json_and_not_found_use_error_envelope(): void
    {
        $this->call(
            'POST',
            '/api/v1/branding',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            '{"broken":',
        )
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'invalid_json');

        $this->getJson('/api/v1/nonexistent-endpoint')
            ->assertStatus(404)
            ->assertHeader('X-Request-Id')
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_web_404_renders_custom_inertia_page(): void
    {
        $this->get('/this-route-does-not-exist')
            ->assertStatus(404)
            ->assertHeader('X-Request-Id')
            ->assertInertia(fn (Assert $page) => $page
                ->component('errors/not-found')
                ->has('requestId')
            );
    }

    public function test_openapi_docs_are_accessible_in_non_production_and_restricted_in_production(): void
    {
        $this->get('/docs/api')->assertOk();
        $json = $this->get('/docs/api/v1.json')->assertOk();
        $this->assertTrue(str_starts_with((string) $json->json('openapi'), '3.1.'));

        $this->app->detectEnvironment(fn (): string => 'production');

        $this->get('/docs/api')->assertForbidden();
        $this->get('/docs/api/v1.json')->assertForbidden();
    }

    public function test_openapi_contract_validation_command_passes(): void
    {
        $exitCode = Artisan::call('openapi:validate');

        $this->assertSame(0, $exitCode);
    }

    public function test_other_peoples_records_look_missing_whatever_is_sent(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $ticket = SupportTicket::query()->create(['user_id' => $owner->id, 'subject' => 'Private', 'status' => 'open', 'priority' => 'normal']);
        $endpoint = WebhookEndpoint::query()->create([
            'user_id' => $owner->id,
            'url' => 'https://hooks.example.com/hook',
            'subscribed_events' => ['ticket.created'],
            'signing_secret_ciphertext' => 'x',
            'enabled' => true,
        ]);
        $this->actingAs($stranger)->withHeader('Referer', (string) config('app.url'))->withSession(['sudo_confirmed_at' => time()]);
        $this->mock(SudoService::class)->shouldReceive('isActive')->andReturn(true);

        // The bodies are invalid on purpose: a 422 would reveal that the record exists.
        $this->getJson("/api/v1/tickets/{$ticket->id}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->postJson("/api/v1/tickets/{$ticket->id}/messages", [])->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->patchJson("/api/v1/webhooks/{$endpoint->id}", ['enabled' => 'maybe'])->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->deleteJson("/api/v1/webhooks/{$endpoint->id}")->assertNotFound();

        $missing = $this->getJson('/api/v1/tickets/999999')->json('error');
        $foreign = $this->getJson("/api/v1/tickets/{$ticket->id}")->json('error');
        unset($missing['request_id'], $foreign['request_id']);
        $this->assertSame($missing, $foreign);
    }
}
