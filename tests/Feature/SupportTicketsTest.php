<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\DomainEvent;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\RuntimeSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupportTicketsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_lifecycle_attachments_internal_notes_notifications_and_events(): void
    {
        Storage::fake('local');
        Mail::fake();

        $owner = User::factory()->create(['email_verified_at' => now()]);
        $other = User::factory()->create(['email_verified_at' => now()]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin->value,
            'email_verified_at' => now(),
        ]);

        // Upload a ready ticket attachment
        $attachment = UploadedFile::fake()->createWithContent('error.txt', 'Stack trace line 1');
        $uploadRes = $this->actingAs($owner)
            ->withHeader('Referer', (string) config('app.url'))
            ->post('/api/v1/uploads', [
                'purpose' => 'ticket',
                'file' => $attachment,
            ])
            ->assertCreated();
        $uploadId = (int) $uploadRes->json('data.id');

        // Owner creates ticket with attachment
        $createRes = $this->actingAs($owner)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/tickets', [
                'subject' => 'Billing export failed',
                'body' => 'Attached the error log.',
                'priority' => 'high',
                'upload_ids' => [$uploadId],
            ])
            ->assertCreated();

        $ticketId = $createRes->json('data.id');
        $this->assertDatabaseHas('domain_events', [
            'event_type' => 'support.ticket_created',
            'aggregate_id' => (string) $ticketId,
        ]);

        // Non-owner gets 404
        $this->actingAs($other)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson("/api/v1/tickets/{$ticketId}")
            ->assertNotFound();

        // Owner cannot post internal note
        $this->actingAs($owner)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson("/api/v1/tickets/{$ticketId}/messages", [
                'body' => 'Trying internal',
                'is_internal' => true,
            ])
            ->assertForbidden();

        // Admin filters queue, updates priority/assignment, posts internal note + public reply
        $this->actingAs($admin)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/admin/tickets?status=open&priority=high')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)
            ->withHeader('Referer', (string) config('app.url'))
            ->patchJson("/api/v1/admin/tickets/{$ticketId}", [
                'status' => 'in_progress',
                'assigned_admin_id' => $admin->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->actingAs($admin)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson("/api/v1/tickets/{$ticketId}/messages", [
                'body' => 'Internal triage note',
                'is_internal' => true,
            ])
            ->assertCreated();

        $this->actingAs($admin)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson("/api/v1/tickets/{$ticketId}/messages", [
                'body' => 'We are investigating this now.',
                'is_internal' => false,
            ])
            ->assertCreated();

        // Owner sees only public messages, never internal notes
        $ownerMessages = $this->actingAs($owner)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson("/api/v1/tickets/{$ticketId}/messages")
            ->assertOk();

        $this->assertCount(2, $ownerMessages->json('data'));
        foreach ($ownerMessages->json('data') as $msg) {
            $this->assertFalse($msg['is_internal']);
        }

        // Owner received a support.reply notification
        $this->assertSame(1, UserNotification::query()->where('user_id', $owner->id)->where('type', 'support.reply')->count());

        // Owner closes ticket and cannot reply after close
        $this->actingAs($owner)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson("/api/v1/tickets/{$ticketId}/close")
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $this->actingAs($owner)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson("/api/v1/tickets/{$ticketId}/messages", ['body' => 'After close'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'ticket_closed');

        $this->assertGreaterThanOrEqual(3, DomainEvent::query()->where('aggregate_id', (string) $ticketId)->count());
    }

    public function test_tickets_feature_flag_blocks_creation_when_disabled(): void
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);

        app(RuntimeSettingsService::class)->set('flag_tickets_enabled', false, $admin, 'Disable tickets', sudoConfirmed: true);

        $this->actingAs($owner)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/tickets', [
                'subject' => 'Blocked',
                'body' => 'Should fail',
            ])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'feature_disabled');
    }
}
