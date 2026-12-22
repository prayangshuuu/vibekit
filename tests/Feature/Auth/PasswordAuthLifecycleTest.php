<?php

namespace Tests\Feature\Auth;

use App\Http\Responses\ParityPasswordResetLinkResponse;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PasswordAuthLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_normalizes_email_hashes_with_argon2id_and_rejects_duplicates(): void
    {
        Notification::fake();

        $response = $this->post('/register', [
            'name' => 'Alice Example',
            'email' => '  Alice.User@Example.COM  ',
            'password' => 'CorrectHorseBatteryStaple1!',
            'password_confirmation' => 'CorrectHorseBatteryStaple1!',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $user = User::query()->where('email_normalized', 'alice.user@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('alice.user@example.com', $user->email);
        $this->assertSame('argon2id', Hash::info($user->password)['algoName']);
        $this->assertSame(0, $user->auth_revision);

        Notification::assertSentTo($user, VerifyEmail::class);

        // Unverified user cannot access verified dashboard
        $this->get('/dashboard')->assertRedirect('/email/verify');

        // Logout and attempt duplicate registration with different casing
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();

        $duplicate = $this->post('/register', [
            'name' => 'Alice Clone',
            'email' => 'ALICE.USER@example.com',
            'password' => 'CorrectHorseBatteryStaple1!',
            'password_confirmation' => 'CorrectHorseBatteryStaple1!',
        ]);

        $duplicate->assertSessionHasErrors(['email']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_email_verification_succeeds_and_rejects_expired_or_tampered_links(): void
    {
        $user = User::factory()->unverified()->create([
            'email' => 'verify@example.com',
        ]);

        $validUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );

        $expiredUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->subMinute(),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );

        // Expired link rejected
        $this->actingAs($user)->get($expiredUrl)->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        // Tampered hash rejected
        $tamperedUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1('other@example.com')],
        );
        $this->actingAs($user)->get($tamperedUrl)->assertForbidden();

        // Valid link verifies user
        $this->actingAs($user)->get($validUrl)->assertRedirect('/dashboard?verified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_login_rotates_session_persists_metadata_and_blocks_suspended_users(): void
    {
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => Hash::make('CorrectHorseBatteryStaple1!'),
            'status' => 'active',
        ]);

        $this->startSession();
        $initialSessionId = session()->getId();

        $response = $this->post('/login', [
            'email' => 'LOGIN@Example.com',
            'password' => 'CorrectHorseBatteryStaple1!',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($initialSessionId, session()->getId());
        $this->assertSame('password', session('auth_method'));
        $this->assertSame(0, session('auth_revision'));

        // Suspended user cannot log in
        $this->post('/logout');
        $user->forceFill(['status' => 'suspended'])->save();

        $this->post('/login', [
            'email' => 'login@example.com',
            'password' => 'CorrectHorseBatteryStaple1!',
        ])->assertSessionHasErrors(['email']);

        $this->assertGuest();
    }

    public function test_forgot_password_has_public_response_parity(): void
    {
        Notification::fake();

        $validUser = User::factory()->create(['email' => 'known@example.com']);
        $suspendedUser = User::factory()->create(['email' => 'locked@example.com', 'status' => 'banned']);

        $resValid = $this->post('/forgot-password', ['email' => 'known@example.com']);
        $resLocked = $this->post('/forgot-password', ['email' => 'locked@example.com']);
        $resMissing = $this->post('/forgot-password', ['email' => 'unknown@example.com']);

        $resValid->assertRedirect()->assertSessionHas('status', ParityPasswordResetLinkResponse::MESSAGE);
        $resLocked->assertRedirect()->assertSessionHas('status', ParityPasswordResetLinkResponse::MESSAGE);
        $resMissing->assertRedirect()->assertSessionHas('status', ParityPasswordResetLinkResponse::MESSAGE);

        Notification::assertSentTo($validUser, ResetPassword::class);
        Notification::assertNotSentTo($suspendedUser, ResetPassword::class);
    }

    public function test_password_reset_bumps_auth_revision_revokes_sessions_and_tokens_and_rejects_replay(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'reset@example.com',
            'password' => Hash::make('OldPassword123!'),
        ]);

        $user->createToken('api-token', ['profile:read']);
        $this->assertDatabaseCount('personal_access_tokens', 1);

        // Simulate an existing DB session row
        DB::table('sessions')->insert([
            'id' => 'old-session-id',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        $this->post('/forgot-password', ['email' => 'reset@example.com'])->assertRedirect();

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        $this->assertNotNull($token);

        // Reset password
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'reset@example.com',
            'password' => 'NewPassword123!@#',
            'password_confirmation' => 'NewPassword123!@#',
        ])->assertRedirect('/login');

        $user->refresh();
        $this->assertSame(1, $user->auth_revision);
        $this->assertTrue(Hash::check('NewPassword123!@#', $user->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session-id']);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Replaying the same reset token must fail
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'reset@example.com',
            'password' => 'AnotherPassword123!@#',
            'password_confirmation' => 'AnotherPassword123!@#',
        ])->assertSessionHasErrors(['email']);

        // Stale session with old auth_revision=0 is invalidated on next request
        $this->actingAs($user)
            ->withSession(['auth_revision' => 0])
            ->get('/dashboard')
            ->assertRedirect('/login');
        $this->assertGuest();
    }
}
