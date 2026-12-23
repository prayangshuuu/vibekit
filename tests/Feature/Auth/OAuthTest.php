<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\OauthIdentity;
use App\Models\User;
use App\Services\RuntimeSettingsService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GithubProvider;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class OAuthTest extends TestCase
{
    use RefreshDatabase;

    private function enableProvider(string $provider = 'google'): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $settings = app(RuntimeSettingsService::class);
        $settings->set('flag_oauth_enabled', true, $admin, 'Enable OAuth', sudoConfirmed: true);
        $settings->set("oauth_{$provider}_client_id", 'client-id', $admin, 'Client ID', sudoConfirmed: true);
        $settings->set("oauth_{$provider}_client_secret", 'client-secret', $admin, 'Client secret', sudoConfirmed: true);
        $settings->set("oauth_{$provider}_enabled", true, $admin, 'Enable provider', sudoConfirmed: true);
    }

    public function test_disabled_provider_and_bad_state_are_rejected(): void
    {
        // Disabled provider returns 403 feature_disabled
        $this->get('/oauth/google/redirect')->assertStatus(403);

        $this->enableProvider('google');

        // Bad/missing session state on callback
        $this->get('/oauth/google/callback')->assertRedirect('/login')->assertSessionHasErrors(['oauth']);

        // Socialite InvalidStateException on callback
        $mockProvider = Mockery::mock(GoogleProvider::class);
        $mockProvider->shouldReceive('enablePKCE')->andReturnSelf();
        $mockProvider->shouldReceive('user')->andThrow(new InvalidStateException);
        Socialite::shouldReceive('buildProvider')->andReturn($mockProvider);

        $this->withSession(['oauth.provider' => 'google', 'oauth.intent' => 'login'])
            ->get('/oauth/google/callback')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['oauth']);
    }

    public function test_unverified_email_and_email_collision_are_rejected(): void
    {
        $this->enableProvider('google');

        // Unverified email rejected
        $unverifiedSocialite = (new SocialiteUser)->setRaw(['sub' => 'g-1', 'email' => 'unv@example.com', 'email_verified' => false]);
        $unverifiedSocialite->id = 'g-1';
        $unverifiedSocialite->email = 'unv@example.com';

        $mockProvider = Mockery::mock(GoogleProvider::class);
        $mockProvider->shouldReceive('enablePKCE')->andReturnSelf();
        $mockProvider->shouldReceive('user')->andReturn($unverifiedSocialite);
        Socialite::shouldReceive('buildProvider')->once()->andReturn($mockProvider);

        $this->withSession(['oauth.provider' => 'google', 'oauth.intent' => 'login'])
            ->get('/oauth/google/callback')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['oauth']);
        $this->assertDatabaseMissing('users', ['email_normalized' => 'unv@example.com']);

        // Email collision rejected (never auto-links by email alone)
        User::factory()->create(['email' => 'existing@example.com']);
        $collisionSocialite = (new SocialiteUser)->setRaw(['sub' => 'g-2', 'email' => 'existing@example.com', 'email_verified' => true]);
        $collisionSocialite->id = 'g-2';
        $collisionSocialite->email = 'existing@example.com';

        $mockProvider2 = Mockery::mock(GoogleProvider::class);
        $mockProvider2->shouldReceive('enablePKCE')->andReturnSelf();
        $mockProvider2->shouldReceive('user')->andReturn($collisionSocialite);
        Socialite::shouldReceive('buildProvider')->andReturn($mockProvider2);

        $this->withSession(['oauth.provider' => 'google', 'oauth.intent' => 'login'])
            ->get('/oauth/google/callback')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['oauth']);
        $this->assertStringContainsString('already exists', session('errors')->first('oauth'));
        $this->assertGuest();
    }

    public function test_verified_signup_mfa_continuation_explicit_link_and_unlink_guard(): void
    {
        $this->enableProvider('github');

        $ghUser = (new SocialiteUser)->setRaw(['id' => 'gh-100', 'node_id' => 'n', 'login' => 'ghuser', 'email' => 'ghuser@example.com']);
        $ghUser->id = 'gh-100';
        $ghUser->name = 'GitHub User';
        $ghUser->email = 'ghuser@example.com';

        $mockProvider = Mockery::mock(GithubProvider::class);
        $mockProvider->shouldReceive('enablePKCE')->andReturnSelf();
        $mockProvider->shouldReceive('user')->andReturn($ghUser);
        Socialite::shouldReceive('buildProvider')->with(GithubProvider::class, Mockery::any())->andReturn($mockProvider);

        // Verified signup creates passwordless user + OauthIdentity
        $this->withSession(['oauth.provider' => 'github', 'oauth.intent' => 'login'])
            ->get('/oauth/github/callback')
            ->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $user = User::query()->where('email_normalized', 'ghuser@example.com')->first();
        $this->assertNotNull($user);
        $this->assertNull($user->password);
        $this->assertDatabaseHas('oauth_identities', [
            'user_id' => $user->id,
            'provider_key' => 'github',
            'provider_subject' => 'gh-100',
        ]);

        // Unlinking last usable primary credential is blocked (409 state_conflict)
        $this->flushSession();
        $this->actingAs($user)
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->deleteJson('/oauth/github')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'state_conflict');

        // Enroll TOTP -> OAuth login preserves MFA continuation
        $totp = app(TotpService::class);
        $enrollment = $totp->beginEnrollment($user);
        $totp->confirmEnrollment($user, (new Google2FA)->getCurrentOtp($enrollment['secret']));

        $this->post('/logout');
        $this->withSession(['oauth.provider' => 'github', 'oauth.intent' => 'login'])
            ->get('/oauth/github/callback')
            ->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        // Explicit sudo link on an existing password account
        $this->enableProvider('google');
        $passwordUser = User::factory()->create(['email' => 'pw@example.com']);
        $gUser = (new SocialiteUser)->setRaw(['sub' => 'g-999', 'email' => 'alt@example.com', 'email_verified' => true]);
        $gUser->id = 'g-999';
        $gUser->email = 'alt@example.com';

        $mockGoogle = Mockery::mock(GoogleProvider::class);
        $mockGoogle->shouldReceive('enablePKCE')->andReturnSelf();
        $mockGoogle->shouldReceive('user')->andReturn($gUser);
        Socialite::shouldReceive('buildProvider')->with(GoogleProvider::class, Mockery::any())->andReturn($mockGoogle);

        $this->actingAs($passwordUser)
            ->withSession([
                'sudo_at' => now()->toIso8601String(),
                'oauth.provider' => 'google',
                'oauth.intent' => 'link',
                'oauth.link_user_id' => $passwordUser->id,
            ])
            ->get('/oauth/google/callback')
            ->assertRedirect('/security/mfa');

        $this->assertTrue(OauthIdentity::query()->where('user_id', $passwordUser->id)->where('provider_key', 'google')->exists());

        // Unlink succeeds because passwordUser has a password
        $this->actingAs($passwordUser)
            ->withSession(['sudo_at' => now()->toIso8601String()])
            ->delete('/oauth/google')
            ->assertRedirect('/security/mfa');

        $this->assertFalse(OauthIdentity::query()->where('user_id', $passwordUser->id)->where('provider_key', 'google')->exists());
    }
}
