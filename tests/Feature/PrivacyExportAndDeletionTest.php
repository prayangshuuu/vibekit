<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AccountDeletion;
use App\Models\AuditEvent;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\Upload;
use App\Models\User;
use App\Models\UserExport;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\PrivacyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PrivacyExportAndDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_sudo_export_privacy_allowlist_and_expiration(): void
    {
        Storage::fake('local');

        $user = User::factory()->create([
            'email_verified_at' => now(),
            'password' => Hash::make('Secret!234'),
        ]);
        $other = User::factory()->create(['email_verified_at' => now()]);

        $ticket = SupportTicket::query()->create([
            'user_id' => $user->id,
            'subject' => 'Exportable ticket',
            'status' => 'open',
            'priority' => 'normal',
        ]);
        SupportMessage::query()->create([
            'ticket_id' => $ticket->id,
            'sender_id' => $user->id,
            'body' => 'Public message',
            'is_internal' => false,
        ]);
        SupportMessage::query()->create([
            'ticket_id' => $ticket->id,
            'sender_id' => $user->id,
            'body' => 'SECRET INTERNAL NOTE',
            'is_internal' => true,
        ]);

        // Requires sudo
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/me/exports')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'sudo_required');

        $this->actingAs($user)
            ->post('/sudo', ['password' => 'Secret!234'])
            ->assertRedirect();

        $res = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/me/exports')
            ->assertStatus(202);

        $exportId = $res->json('data.id');

        // Rate limit: 1 export per 24h
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/me/exports')
            ->assertStatus(429);

        // Non-owner gets 404
        $this->actingAs($other)
            ->post('/sudo', ['password' => 'password'])
            ->assertRedirect();

        $this->actingAs($other)
            ->withHeader('Referer', (string) config('app.url'))
            ->get("/api/v1/me/exports/{$exportId}/download")
            ->assertNotFound();

        // Owner downloads export; verify internal notes & password hashes are excluded
        $this->actingAs($user)
            ->post('/sudo', ['password' => 'Secret!234'])
            ->assertRedirect();

        $dl = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->get("/api/v1/me/exports/{$exportId}/download")
            ->assertOk();

        $content = $dl->streamedContent();
        $this->assertStringContainsString('Exportable ticket', $content);
        $this->assertStringNotContainsString('SECRET INTERNAL NOTE', $content);
        $this->assertStringNotContainsString('Secret!234', $content);

        // Expired export returns 404
        UserExport::query()->whereKey($exportId)->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->get("/api/v1/me/exports/{$exportId}/download")
            ->assertNotFound();
    }

    public function test_account_deletion_revokes_cancels_side_effects_protects_last_admin_and_purges_with_redaction(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create([
            'role' => UserRole::Admin->value,
            'email_verified_at' => now(),
            'password' => Hash::make('AdminPass!234'),
        ]);

        // Last admin protection
        $this->actingAs($admin)
            ->post('/sudo', ['password' => 'AdminPass!234'])
            ->assertRedirect();

        $this->actingAs($admin)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/me/deletion', ['confirmation' => 'DELETE'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'last_admin_protected');

        // Regular user deletion
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'password' => Hash::make('UserPass!234'),
        ]);
        Storage::disk('local')->put('uploads/user-blob.txt', 'private');
        $upload = Upload::query()->create([
            'owner_id' => $user->id,
            'purpose' => 'ticket',
            'disk' => 'local',
            'object_key' => 'uploads/user-blob.txt',
            'file_name' => 'user-blob.txt',
            'detected_mime' => 'text/plain',
            'byte_size' => 7,
            'sha256' => hash('sha256', 'private'),
            'status' => 'ready',
        ]);

        $endpoint = WebhookEndpoint::query()->create([
            'user_id' => $user->id,
            'url' => 'https://hooks.example.com/del',
            'subscribed_events' => ['ticket.created'],
            'signing_secret_ciphertext' => 'enc',
            'enabled' => true,
        ]);
        $pendingDelivery = WebhookDelivery::query()->create([
            'delivery_uuid' => (string) Str::uuid(),
            'endpoint_id' => $endpoint->id,
            'user_id' => $user->id,
            'event' => 'ticket.created',
            'payload' => ['a' => 1],
            'status' => 'pending',
        ]);

        $this->actingAs($user)
            ->post('/sudo', ['password' => 'UserPass!234'])
            ->assertRedirect();

        $beforeRevision = $user->auth_revision;

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/me/deletion', ['confirmation' => 'DELETE'])
            ->assertNoContent();

        $user->refresh();
        $this->assertSame('deletion_pending', $user->status);
        $this->assertGreaterThan($beforeRevision, $user->auth_revision);
        $this->assertSame('cancelled', $pendingDelivery->fresh()->status);

        $deletion = AccountDeletion::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('grace', $deletion->status);

        // Controlled recovery during grace period
        $privacy = app(PrivacyService::class);
        $privacy->recoverDeletion($admin, $user, 'User changed mind');
        $this->assertSame('active', $user->fresh()->status);
        $this->assertSame('cancelled', $deletion->fresh()->status);

        // Request deletion again and fast-forward purge_after to test hard purge
        $this->actingAs($user)
            ->post('/sudo', ['password' => 'UserPass!234'])
            ->assertRedirect();

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/me/deletion', ['confirmation' => 'DELETE'])
            ->assertNoContent();

        $deletion->refresh();
        $deletion->forceFill(['purge_after' => now()->subMinute()])->save();
        $privacy->purge($deletion);

        $this->assertSame('purged', $deletion->fresh()->status);
        $this->assertSame('Deleted User', $user->fresh()->name);
        $this->assertDatabaseMissing('uploads', ['id' => $upload->id]);
        Storage::disk('local')->assertMissing('uploads/user-blob.txt');
        $this->assertTrue(
            AuditEvent::query()->where('actor_id', $user->id)->where('actor_ref', 'redacted-user:'.$user->id)->exists()
        );
    }
}
