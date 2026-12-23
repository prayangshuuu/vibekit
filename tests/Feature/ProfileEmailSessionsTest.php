<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\EmailChangedNoticeNotification;
use App\Notifications\EmailChangeOtpNotification;
use App\Services\SignInEventService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileEmailSessionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_name_update_and_bearer_token_rejection_on_session_routes(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);
        $token = $user->createToken('api', ['profile:read'])->plainTextToken;

        // Bearer token cannot access session-only PATCH /api/v1/me
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/v1/me', ['name' => 'Token Attempt'])
            ->assertForbidden();

        // First-party session succeeds
        $this->flushHeaders()
            ->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->patchJson('/api/v1/me', ['name' => 'New Name'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name');

        $this->assertSame('New Name', $user->fresh()->name);

        // Fields that this endpoint does not change are refused, not ignored.
        $this->patchJson('/api/v1/me', ['email' => 'other@example.com'])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['email']]]);
    }

    public function test_email_change_keeps_email_unchanged_before_otp_enforces_uniqueness_and_notifies_old_address(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'old@example.com']);
        $other = User::factory()->create(['email' => 'taken@example.com']);

        // Start change to taken email -> still returns generic 202 without sending OTP
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->postJson('/api/v1/me/email-change', ['email' => 'TAKEN@example.com'])
            ->assertStatus(202);

        $this->assertSame('old@example.com', $user->fresh()->email);
        Notification::assertNothingSent();

        // Start change to available email
        $res = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->postJson('/api/v1/me/email-change', ['email' => 'New.Addr@Example.com'])
            ->assertStatus(202)
            ->json('data');

        // Email must remain unchanged before OTP confirmation
        $this->assertSame('old@example.com', $user->fresh()->email);

        $code = null;
        Notification::assertSentTo(
            new AnonymousNotifiable,
            EmailChangeOtpNotification::class,
            function (EmailChangeOtpNotification $n, array $channels, object $notifiable) use (&$code): bool {
                if (($notifiable->routes['mail'] ?? null) === 'new.addr@example.com') {
                    $code = $n->code;

                    return true;
                }

                return false;
            },
        );
        $this->assertNotNull($code);

        // Confirm with OTP
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->postJson('/api/v1/me/email-change/confirm', [
                'challenge_id' => $res['challenge_id'],
                'code' => $code,
            ])
            ->assertNoContent();

        $this->assertSame('new.addr@example.com', $user->fresh()->email);
        Notification::assertSentTo(
            new AnonymousNotifiable,
            EmailChangedNoticeNotification::class,
            fn (EmailChangedNoticeNotification $n, array $channels, object $notifiable): bool => ($notifiable->routes['mail'] ?? null) === 'old@example.com',
        );
    }

    public function test_password_change_and_immediate_session_revocation(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        app(SignInEventService::class)->record(request(), $user, 'password', 'succeeded');

        // Insert another active session for $user and one for $otherUser
        DB::table('sessions')->insert([
            [
                'id' => 'other-user-session',
                'opaque_id' => 'opaque-other-1',
                'user_id' => $user->id,
                'ip_address' => '127.0.0.2',
                'user_agent' => 'Chrome/120',
                'payload' => base64_encode('x'),
                'last_activity' => time() - 60,
                'auth_revision' => 0,
            ],
            [
                'id' => 'foreign-session',
                'opaque_id' => 'opaque-foreign-1',
                'user_id' => $otherUser->id,
                'ip_address' => '127.0.0.3',
                'user_agent' => 'Firefox/120',
                'payload' => base64_encode('y'),
                'last_activity' => time() - 60,
                'auth_revision' => 0,
            ],
        ]);

        // List sign-ins
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/me/sign-ins')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // List sessions (only own sessions)
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/me/sessions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'opaque-other-1');

        // Cannot revoke another user's session (404)
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->deleteJson('/api/v1/me/sessions/opaque-foreign-1')
            ->assertNotFound();

        // Revoke own other session -> deletes row and bumps auth_revision
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->deleteJson('/api/v1/me/sessions/opaque-other-1')
            ->assertNoContent();

        $this->assertDatabaseMissing('sessions', ['opaque_id' => 'opaque-other-1']);
        $this->assertSame(1, $user->fresh()->auth_revision);

        // Stale session with auth_revision=0 is immediately invalidated on next request
        $this->flushHeaders()
            ->actingAs($user->fresh())
            ->withSession(['auth_revision' => 0])
            ->get('/dashboard')
            ->assertRedirect('/login');
        $this->assertGuest('web');

        // Change password
        $this->actingAs($user->fresh())
            ->withHeader('Referer', (string) config('app.url'))
            ->withSession(['sudo_at' => now()->toIso8601String(), 'auth_revision' => 1])
            ->postJson('/api/v1/me/password', [
                'password' => 'BrandNewPassword123!',
                'password_confirmation' => 'BrandNewPassword123!',
                'revoke_other_sessions' => true,
            ])
            ->assertNoContent();

        $this->assertTrue(Hash::check('BrandNewPassword123!', (string) $user->fresh()->password));
    }
}
