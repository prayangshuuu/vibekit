<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\EmailOtpController;
use App\Models\AuthChallenge;
use App\Models\User;
use App\Notifications\LoginOtpNotification;
use App\Services\EmailOtpService;
use App\Services\RuntimeSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\NullSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OtpLockoutTurnstileDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }

    public function test_otp_issuance_returns_generic_acknowledgements_and_only_notifies_verified_active_users(): void
    {
        Notification::fake();

        $verified = User::factory()->create(['email' => 'verified@example.com']);
        $unverified = User::factory()->unverified()->create(['email' => 'unverified@example.com']);

        $this->post('/login/otp', ['email' => 'verified@example.com'])
            ->assertRedirect(route('login.otp'))
            ->assertSessionHas('status', EmailOtpController::GENERIC_ISSUANCE_MESSAGE);

        $this->flushSession();
        $this->post('/login/otp', ['email' => 'unverified@example.com'])
            ->assertRedirect(route('login.otp'))
            ->assertSessionHas('status', EmailOtpController::GENERIC_ISSUANCE_MESSAGE);

        $this->flushSession();
        $this->post('/login/otp', ['email' => 'missing@example.com'])
            ->assertRedirect(route('login.otp'))
            ->assertSessionHas('status', EmailOtpController::GENERIC_ISSUANCE_MESSAGE);

        Notification::assertSentTo($verified, LoginOtpNotification::class);
        Notification::assertNotSentTo($unverified, LoginOtpNotification::class);
    }

    public function test_otp_is_session_bound_single_use_and_expires(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'otp@example.com']);

        $this->post('/login/otp', ['email' => 'otp@example.com'])->assertRedirect(route('login.otp'));

        $code = null;
        Notification::assertSentTo($user, LoginOtpNotification::class, function (LoginOtpNotification $n) use (&$code): bool {
            $code = $n->code;

            return true;
        });

        $challengeId = (string) session('otp_challenge_id');
        $this->assertNotNull($code);
        $this->assertNotSame('', $challengeId);

        // A different session cannot redeem this challenge
        $otherRequest = Request::create('/login/otp/verify', 'POST');
        $otherRequest->setLaravelSession(new Store('other', new NullSessionHandler, 'different-session-id-123'));

        try {
            app(EmailOtpService::class)->verifyLoginOtp($otherRequest, $challengeId, (string) $code);
            $this->fail('Expected ValidationException for mismatched session.');
        } catch (ValidationException) {
            $this->assertGuest();
        }

        // Original session redeems successfully
        $this->post('/login/otp/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        // Replay of consumed OTP fails
        $this->post('/logout');
        $this->post('/login/otp/verify', [
            'challenge_id' => $challengeId,
            'code' => $code,
        ])->assertSessionHasErrors(['code']);
        $this->assertGuest();
    }

    public function test_expired_otp_is_rejected(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'expired-otp@example.com']);
        $this->post('/login/otp', ['email' => 'expired-otp@example.com']);

        $code = null;
        Notification::assertSentTo($user, LoginOtpNotification::class, function (LoginOtpNotification $n) use (&$code): bool {
            $code = $n->code;

            return true;
        });

        $challengeId = (string) session('otp_challenge_id');
        AuthChallenge::query()->where('challenge', $challengeId)->update([
            'expires_at' => now()->subMinute(),
        ]);

        $this->post('/login/otp/verify', [
            'challenge_id' => $challengeId,
            'code' => (string) $code,
        ])->assertSessionHasErrors(['code']);
        $this->assertGuest();
    }

    public function test_brute_force_attempts_trigger_lockout_and_record_sign_in_events(): void
    {
        $user = User::factory()->create(['email' => 'brute@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
                ->post('/login', [
                    'email' => 'brute@example.com',
                    'password' => 'wrong-password',
                ])
                ->assertSessionHasErrors(['email']);
        }

        // 6th attempt even with correct password is locked out (302 lockout validation or 429 throttle)
        $sixth = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->post('/login', [
                'email' => 'brute@example.com',
                'password' => 'password',
            ]);

        $this->assertTrue(in_array($sixth->getStatusCode(), [302, 429], true));
        $this->assertGuest();
        $this->assertDatabaseHas('sign_in_events', [
            'user_id' => $user->id,
            'method' => 'password',
            'status' => 'locked',
        ]);
    }

    public function test_turnstile_validates_server_side_when_enabled(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $settings = app(RuntimeSettingsService::class);
        $settings->set('turnstile_site_key', 'site-key-123', $admin, 'Set site key', sudoConfirmed: true);
        $settings->set('turnstile_secret_key', 'secret-key-123', $admin, 'Set secret key', sudoConfirmed: true);
        $settings->set('flag_turnstile_enabled', true, $admin, 'Enable Turnstile', sudoConfirmed: true);

        $expectedHost = (string) parse_url((string) config('app.url'), PHP_URL_HOST);

        // Missing token rejected
        $this->post('/login/otp', ['email' => 'user@example.com'])
            ->assertSessionHasErrors(['cf-turnstile-response']);

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::sequence()
                ->push(['success' => false], 200)
                ->push([
                    'success' => true,
                    'hostname' => $expectedHost,
                    'action' => 'otp',
                ], 200),
        ]);

        // 1st call: provider rejection
        $this->post('/login/otp', [
            'email' => 'user@example.com',
            'cf-turnstile-response' => 'bad-token',
        ])->assertSessionHasErrors(['cf-turnstile-response']);

        // 2nd call: valid provider response with matching hostname and action
        $this->post('/login/otp', [
            'email' => 'user@example.com',
            'cf-turnstile-response' => 'valid-token',
        ])->assertRedirect(route('login.otp'));
    }

    public function test_demo_inbox_works_in_local_demo_mode_and_is_rejected_in_production(): void
    {
        config(['vibekit.demo_mode' => true]);
        Notification::fake();

        User::factory()->create(['email' => 'demo@example.com']);
        $this->post('/login/otp', ['email' => 'demo@example.com'])->assertRedirect(route('login.otp'));

        $this->getJson('/demo/inbox')
            ->assertOk()
            ->assertJsonPath('data.0.to', 'demo@example.com');

        // Production rejects demo inbox even if demo_mode=true
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->getJson('/demo/inbox')->assertNotFound();
    }
}
