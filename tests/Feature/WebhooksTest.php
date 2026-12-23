<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\WebhookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebhooksTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_signing_egress_policy_retries_and_endpoint_deletion(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'password' => Hash::make('Secret!234'),
        ]);

        $this->actingAs($user)
            ->post('/sudo', ['password' => 'Secret!234'])
            ->assertRedirect();

        // Reject private / localhost / HTTP destinations
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/webhooks', [
                'url' => 'https://127.0.0.1/hook',
                'subscribed_events' => ['ticket.created'],
            ])
            ->assertUnprocessable();

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/webhooks', [
                'url' => 'http://hooks.example.com/hook',
                'subscribed_events' => ['ticket.created'],
            ])
            ->assertUnprocessable();

        // Create valid HTTPS endpoint
        $createRes = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/webhooks', [
                'url' => 'https://hooks.example.com/receiver',
                'subscribed_events' => ['ticket.created'],
            ])
            ->assertCreated();

        $endpointId = $createRes->json('data.id');
        $secret = $createRes->json('data.signing_secret');
        $this->assertStringStartsWith('whsec_', $secret);

        // Deterministic transport verifies exact HMAC-SHA256 signature over "{id}.{ts}.{rawBody}"
        Http::fake([
            'https://hooks.example.com/receiver' => Http::sequence()
                ->push('ok', 200)
                ->push('err', 500)
                ->push('err', 503)
                ->push('err', 429)
                ->push('err', 500)
                ->push('err', 500)
                ->push('recovered', 200),
        ]);

        $webhooks = app(WebhookService::class);
        $webhooks->enqueueForOwner($user, 'ticket.created', ['ticket_id' => '42', 'status' => 'open']);

        Http::assertSent(function (HttpClientRequest $req) use ($secret): bool {
            $id = $req->header('Webhook-Id')[0] ?? '';
            $ts = $req->header('Webhook-Timestamp')[0] ?? '';
            $sig = $req->header('Webhook-Signature')[0] ?? '';
            $expected = 'v1='.hash_hmac('sha256', "{$id}.{$ts}.".$req->body(), $secret);

            return hash_equals($expected, $sig);
        });

        $delivery = WebhookDelivery::query()->where('endpoint_id', $endpointId)->firstOrFail();
        $this->assertSame('succeeded', $delivery->status);

        // Bounded retries -> failed after 5 attempts, then manual retry succeeds
        $webhooks->enqueueForOwner($user, 'ticket.created', ['ticket_id' => '43', 'status' => 'open']);
        $failedDelivery = WebhookDelivery::query()->where('endpoint_id', $endpointId)->orderByDesc('id')->firstOrFail();
        $this->assertSame('failed', $failedDelivery->status);
        $this->assertSame(5, $failedDelivery->attempt_count);

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson("/api/v1/webhooks/{$endpointId}/deliveries/{$failedDelivery->id}/retry")
            ->assertAccepted();

        $this->assertSame('succeeded', $failedDelivery->fresh()->status);

        // Rotate secret returns new secret
        $rotateRes = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson("/api/v1/webhooks/{$endpointId}/rotate-secret")
            ->assertOk();
        $this->assertNotSame($secret, $rotateRes->json('data.signing_secret'));

        // Endpoint deletion cancels pending deliveries
        $pending = WebhookDelivery::query()->create([
            'delivery_uuid' => (string) Str::uuid(),
            'endpoint_id' => $endpointId,
            'user_id' => $user->id,
            'event' => 'ticket.created',
            'payload' => ['test' => true],
            'status' => 'pending',
        ]);

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->deleteJson("/api/v1/webhooks/{$endpointId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('webhook_endpoints', ['id' => $endpointId]);
        $this->assertNull(WebhookEndpoint::query()->find($endpointId));
        $this->assertNull(WebhookDelivery::query()->find($pending->id));
    }

    public function test_disabled_account_cancels_webhook_delivery(): void
    {
        Http::fake();

        $user = User::factory()->create(['email_verified_at' => now()]);
        $webhooks = app(WebhookService::class);
        $created = $webhooks->createEndpoint($user, 'https://hooks.example.com/disabled', ['ticket.created']);

        $delivery = WebhookDelivery::query()->create([
            'delivery_uuid' => (string) Str::uuid(),
            'endpoint_id' => $created['endpoint']->id,
            'user_id' => $user->id,
            'event' => 'ticket.created',
            'payload' => ['test' => true],
            'status' => 'pending',
        ]);

        $user->forceFill(['status' => 'suspended'])->save();
        $webhooks->deliver($delivery);

        $this->assertSame('cancelled', $delivery->fresh()->status);
        Http::assertNothingSent();
    }
}
