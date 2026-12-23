<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\OauthIdentity;
use App\Models\User;
use App\Services\RuntimeSettingsService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PasswordlessAccountTest extends TestCase
{
    use RefreshDatabase;

    private function enableGithub(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $settings = app(RuntimeSettingsService::class);
        foreach (['flag_oauth_enabled' => true, 'oauth_github_client_id' => 'id', 'oauth_github_client_secret' => 'secret', 'oauth_github_enabled' => true] as $key => $value) {
            $settings->set($key, $value, $admin, 'Test', sudoConfirmed: true);
        }
    }

    public function test_account_without_password_or_passkey_can_get_a_link_to_set_one(): void
    {
        Notification::fake();
        $user = User::factory()->create(['password' => null]);

        $this->actingAs($user)->getJson('/sudo/methods')
            ->assertOk()
            ->assertExactJson(['data' => ['confirmed' => false, 'password' => false, 'passkey' => false, 'totp' => false]]);

        $this->post('/sudo/password-link')->assertRedirect('/login')->assertSessionHas('status');
        $this->assertGuest();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $mail) use ($user): bool {
            $this->post('/reset-password', [
                'token' => $mail->token,
                'email' => $user->email,
                'password' => 'A-brand-new-Pass!42',
                'password_confirmation' => 'A-brand-new-Pass!42',
            ])->assertSessionHasNoErrors();

            return true;
        });

        $this->actingAs($user->fresh())->post('/sudo', ['password' => 'A-brand-new-Pass!42'])->assertSessionHasNoErrors();
        $this->getJson('/sudo/methods')->assertJsonPath('data.confirmed', true)->assertJsonPath('data.password', true);
    }

    public function test_password_link_is_refused_when_a_password_exists_and_keeps_the_session(): void
    {
        Notification::fake();
        $this->actingAs(User::factory()->create())->postJson('/sudo/password-link')->assertStatus(409);

        $this->assertAuthenticated();
        Notification::assertNothingSent();
    }

    public function test_pages_offer_only_the_providers_that_are_available(): void
    {
        $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page->where('oauthProviders', []));

        $this->enableGithub();
        $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page->where('oauthProviders', ['github']));
        $this->get('/register')->assertInertia(fn (AssertableInertia $page) => $page->where('oauthProviders', ['github']));

        // Google is disabled, but stays listed because it is linked and can still be disconnected.
        $user = User::factory()->create();
        OauthIdentity::query()->create(['user_id' => $user->id, 'provider_key' => 'google', 'provider_subject' => 'g-1', 'linked_at' => now()]);
        $this->actingAs($user)->get('/security/mfa')->assertInertia(fn (AssertableInertia $page) => $page->where('connections', [
            ['key' => 'google', 'enabled' => false, 'linked' => true],
            ['key' => 'github', 'enabled' => true, 'linked' => false],
        ]));
    }

    public function test_cancelling_at_the_provider_returns_to_a_page_that_shows_why(): void
    {
        $this->enableGithub();

        $this->withSession(['oauth.provider' => 'github', 'oauth.intent' => 'login'])
            ->get('/oauth/github/callback?error=access_denied')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['oauth' => 'Github sign-in was cancelled.']);

        $this->actingAs(User::factory()->create())
            ->withSession(['oauth.provider' => 'github', 'oauth.intent' => 'link'])
            ->get('/oauth/github/callback?error=access_denied')
            ->assertRedirect('/security/mfa')
            ->assertSessionHasErrors(['oauth']);
    }
}
