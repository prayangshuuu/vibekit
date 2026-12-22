<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserTotpCredential;
use App\Services\TotpService;
use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TotpRecoverySudoTest extends TestCase
{
    use RefreshDatabase;

    public function test_totp_enrollment_requires_sudo_encrypts_seed_and_unlocks_admin_panel(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);

        // Locked before TOTP enrollment
        $this->actingAs($admin)->get('/admin')->assertForbidden();

        // Enrollment requires sudo
        $this->actingAs($admin)
            ->post('/security/mfa/totp/begin')
            ->assertRedirect('/sudo');

        // Confirm sudo with password (no TOTP enrolled yet)
        $this->actingAs($admin)
            ->post('/sudo', ['password' => 'password'])
            ->assertRedirect();

        // Begin enrollment
        $this->actingAs($admin)
            ->post('/security/mfa/totp/begin')
            ->assertRedirect('/security/mfa');

        $cred = UserTotpCredential::query()->where('user_id', $admin->id)->first();
        $this->assertNotNull($cred);
        $this->assertNull($cred->confirmed_at);

        $secret = Crypt::decryptString($cred->secret_ciphertext);
        $code = (new Google2FA)->getCurrentOtp($secret);

        // Confirm enrollment
        $this->actingAs($admin)
            ->post('/security/mfa/totp/confirm', ['code' => $code])
            ->assertRedirect('/security/mfa')
            ->assertSessionHas('totp_recovery_codes');

        $this->assertTrue($admin->fresh()->hasEnrolledTotp());
        $this->assertDatabaseHas('recovery_codes', ['user_id' => $admin->id, 'used_at' => null]);

        // Admin panel is now accessible
        $this->actingAs($admin->fresh())->get('/admin')->assertOk();
    }

    public function test_stale_and_repeated_totp_codes_are_rejected(): void
    {
        $user = User::factory()->create();
        $totp = app(TotpService::class);
        $enrollment = $totp->beginEnrollment($user);
        $google2fa = new Google2FA;
        $code = $google2fa->getCurrentOtp($enrollment['secret']);
        $totp->confirmEnrollment($user, $code);

        // Same TOTP code in the same time step cannot be replayed
        $this->assertFalse($totp->verifyTotp($user, $code));

        // Stale code from 2 minutes ago is rejected
        $staleCode = $google2fa->oathTotp($enrollment['secret'], $google2fa->getTimestamp() - 4);
        $this->assertFalse($totp->verifyTotp($user, $staleCode));
    }

    public function test_recovery_code_redemption_is_single_use_and_unified_challenge_works(): void
    {
        $user = User::factory()->create();
        $totp = app(TotpService::class);
        $enrollment = $totp->beginEnrollment($user);
        $code = (new Google2FA)->getCurrentOtp($enrollment['secret']);
        $recoveryCodes = $totp->confirmEnrollment($user, $code);

        // Password login redirects to unified /two-factor-challenge
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        // Redeem first recovery code
        $firstRecovery = $recoveryCodes[0];
        $this->post('/two-factor-challenge', [
            'recovery_code' => $firstRecovery,
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        // Replaying the same recovery code fails
        $this->assertFalse($totp->redeemRecoveryCode($user, $firstRecovery));
    }

    public function test_sudo_expires_after_10_minutes_and_last_admin_factor_is_protected(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $totp = app(TotpService::class);
        $enrollment = $totp->beginEnrollment($admin);
        $code = (new Google2FA)->getCurrentOtp($enrollment['secret']);
        $totp->confirmEnrollment($admin, $code);

        // Sudo expires after 10 minutes
        $this->actingAs($admin)
            ->withSession(['sudo_at' => now()->subMinutes(11)->toIso8601String()])
            ->post('/security/mfa/totp/recovery-codes')
            ->assertRedirect('/sudo');

        // Admin cannot disable their TOTP factor
        $this->expectException(ApiException::class);
        $totp->disable($admin);
    }
}
