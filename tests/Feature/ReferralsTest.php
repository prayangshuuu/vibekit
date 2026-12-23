<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ReferralConversion;
use App\Models\ReferralInvite;
use App\Models\ReferralRewardLedger;
use App\Models\User;
use App\Services\ReferralService;
use App\Services\RuntimeSettingsService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReferralsTest extends TestCase
{
    use RefreshDatabase;

    public function test_referral_invite_to_reward_and_guards(): void
    {
        Mail::fake();

        $admin = User::factory()->create([
            'role' => UserRole::Admin->value,
            'email_verified_at' => now(),
            'password' => Hash::make('AdminPass!234'),
        ]);
        app(RuntimeSettingsService::class)->set('flag_referrals_enabled', true, $admin, 'Enable referrals', sudoConfirmed: true);

        $referrer = User::factory()->create(['email_verified_at' => now()]);

        // Get or create referral code & stats
        $meRes = $this->actingAs($referrer)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/referrals/me')
            ->assertOk();

        $code = $meRes->json('data.code');

        // Public click tracking sets first-touch cookie
        $clickRes = $this->get("/r/{$code}");
        $clickRes->assertRedirect('/register');
        $clickRes->assertCookie(ReferralService::CODE_COOKIE, $code);

        // Send email invite (masked in list)
        $inviteRes = $this->actingAs($referrer)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/referrals/invites', ['email' => 'friend@example.com'])
            ->assertAccepted();
        $inviteId = $inviteRes->json('data.invite_id');
        $this->assertNotNull($inviteId);

        $this->actingAs($referrer)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/referrals/invites')
            ->assertOk()
            ->assertJsonPath('data.0.email_masked', 'f***@example.com');

        // Expired invite link returns 410
        $expiredToken = 'expired-token-value';
        ReferralInvite::query()->create([
            'referrer_id' => $referrer->id,
            'email_normalized' => 'old@example.com',
            'email_masked' => 'o***@example.com',
            'token_hash' => hash('sha256', $expiredToken),
            'status' => 'pending',
            'expires_at' => now()->subMinute(),
        ]);
        $this->get("/referrals/invite/{$expiredToken}")->assertStatus(410);

        // Self-referral is ignored
        $referrals = app(ReferralService::class);
        $this->assertNull($referrals->attributeSignup($referrer, $code));

        // Attribute new user signup once (conflicting attribution cannot overwrite)
        $referred = User::factory()->create(['email' => 'friend@example.com', 'email_verified_at' => null]);
        $otherReferrer = User::factory()->create(['email_verified_at' => now()]);
        $otherCode = $referrals->getOrCreateCode($otherReferrer)->code;

        $conv = $referrals->attributeSignup($referred, $code);
        $this->assertNotNull($conv);
        $this->assertSame($referrer->id, $conv->referrer_id);

        // Conflicting second attribution returns original conversion
        $secondAttempt = $referrals->attributeSignup($referred, $otherCode);
        $this->assertSame($referrer->id, $secondAttempt?->referrer_id);

        // Verify email qualifies conversion
        $referred->forceFill(['email_verified_at' => now()])->save();
        event(new Verified($referred));

        $conv->refresh();
        $this->assertSame('qualified', $conv->status);

        // Admin leaderboard & sudo-gated once-only reward
        $this->actingAs($admin)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/admin/referrals/leaderboard')
            ->assertOk();
        $this->getJson('/api/v1/admin/referrals/leaderboard?from=not-a-date')->assertUnprocessable();

        $this->actingAs($admin)
            ->post('/sudo', ['password' => 'AdminPass!234'])
            ->assertRedirect();

        $this->actingAs($admin)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson("/api/v1/admin/referrals/{$conv->id}/review", [
                'decision' => 'reward',
                'reason' => 'Verified qualified signup',
            ])
            ->assertNoContent();

        $this->assertSame(1, ReferralRewardLedger::query()->where('conversion_id', $conv->id)->count());

        // Second reward attempt fails with 409
        $this->actingAs($admin)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson("/api/v1/admin/referrals/{$conv->id}/review", [
                'decision' => 'reward',
                'reason' => 'Duplicate attempt',
            ])
            ->assertConflict();

        // Disabled feature flag blocks referral endpoints
        app(RuntimeSettingsService::class)->set('flag_referrals_enabled', false, $admin, 'Disable referrals', sudoConfirmed: true);
        $this->actingAs($referrer)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/referrals/me')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'feature_disabled');

        // Keep Registered import used cleanly
        $this->assertTrue(class_exists(Registered::class));
        $this->assertSame(1, ReferralConversion::query()->where('id', $conv->id)->count());
    }
}
