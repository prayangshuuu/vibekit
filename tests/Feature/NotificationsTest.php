<?php

namespace Tests\Feature;

use App\Mail\TemplatedNotificationMail;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifications_respect_preferences_idempotency_and_required_bypass(): void
    {
        Mail::fake();

        $user = User::factory()->create(['email_verified_at' => now()]);
        $service = app(NotificationService::class);

        // Default: both in-app and email
        $n1 = $service->notify(
            user: $user,
            type: 'support.reply',
            title: 'New reply',
            body: 'An agent replied to your ticket.',
            actionUrl: 'https://example.test/tickets/1',
            idempotencyKey: 'ticket-1-msg-1',
        );
        $this->assertNotNull($n1);
        Mail::assertSent(TemplatedNotificationMail::class, 1);

        // Idempotent duplicate does not create a second notification or send a second email
        $dup = $service->notify(
            user: $user,
            type: 'support.reply',
            title: 'New reply',
            body: 'An agent replied to your ticket.',
            idempotencyKey: 'ticket-1-msg-1',
        );
        $this->assertSame($n1->id, $dup?->id);
        Mail::assertSent(TemplatedNotificationMail::class, 1);

        // Opt out of support.reply via API
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->patchJson('/api/v1/me/notification-preferences', [
                'type' => 'support.reply',
                'in_app_enabled' => false,
                'email_enabled' => false,
            ])
            ->assertOk();

        $suppressed = $service->notify(
            user: $user,
            type: 'support.reply',
            title: 'Suppressed',
            body: 'Should not deliver.',
        );
        $this->assertNull($suppressed);
        Mail::assertSent(TemplatedNotificationMail::class, 1);

        // Required notice bypasses opt-out
        $required = $service->notify(
            user: $user,
            type: 'support.reply',
            title: 'Security notice',
            body: 'Mandatory notice.',
            isRequired: true,
        );
        $this->assertNotNull($required);
        Mail::assertSent(TemplatedNotificationMail::class, 2);

        // Feed, mark read, and read-all
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 2);

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->patchJson("/api/v1/notifications/{$n1->id}")
            ->assertOk();

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/notifications/read-all')
            ->assertNoContent();

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 0);

        // Non-owner cannot mark read (404)
        $other = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($other)
            ->withHeader('Referer', (string) config('app.url'))
            ->patchJson("/api/v1/notifications/{$n1->id}")
            ->assertNotFound();
    }
}
