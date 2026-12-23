<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\RecoveryCode;
use App\Models\User;
use App\Models\UserTotpCredential;
use App\Support\Api\ApiException;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class TotpService
{
    private const RECOVERY_CODE_COUNT = 8;

    public function __construct(private readonly AuditService $audit) {}

    /**
     * Start or reset pending TOTP enrollment and return one-time secret + SVG QR.
     *
     * @return array{secret: string, otpauth_url: string, qr_svg: string}
     */
    public function beginEnrollment(User $user): array
    {
        if ($user->hasEnrolledTotp()) {
            throw ValidationException::withMessages([
                'code' => ['Two-factor authentication is already enabled. Disable it before enrolling a new authenticator.'],
            ]);
        }

        $google2fa = new Google2FA;
        $secret = $google2fa->generateSecretKey();
        $issuer = (string) config('app.name', 'vibekit');
        $otpauthUrl = $google2fa->getQRCodeUrl($issuer, $user->email, $secret);

        UserTotpCredential::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'secret_ciphertext' => Crypt::encryptString($secret),
                'confirmed_at' => null,
                'last_accepted_step' => null,
            ],
        );

        $writer = new Writer(new ImageRenderer(new RendererStyle(200), new SvgImageBackEnd));
        $qrSvg = $writer->writeString($otpauthUrl);

        return [
            'secret' => $secret,
            'otpauth_url' => $otpauthUrl,
            'qr_svg' => $qrSvg,
        ];
    }

    /**
     * Confirm TOTP enrollment with a valid code and generate one-time recovery codes.
     *
     * @return list<string>
     */
    public function confirmEnrollment(User $user, string $code): array
    {
        $google2fa = new Google2FA;

        return DB::transaction(function () use ($user, $code, $google2fa): array {
            $cred = UserTotpCredential::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $cred instanceof UserTotpCredential) {
                throw ValidationException::withMessages(['code' => ['TOTP enrollment has not been started.']]);
            }

            $secret = Crypt::decryptString($cred->secret_ciphertext);
            $step = $google2fa->verifyKeyNewer($secret, trim($code), $cred->last_accepted_step, 1);

            if ($step === false) {
                throw ValidationException::withMessages(['code' => ['The authenticator code is invalid or stale.']]);
            }

            $cred->forceFill([
                'confirmed_at' => now(),
                'last_accepted_step' => is_int($step) ? $step : $google2fa->getTimestamp(),
            ])->save();

            $codes = $this->replaceRecoveryCodes($user);

            $this->audit->record(
                action: 'mfa.totp_enrolled',
                outcome: 'success',
                actor: $user,
                subjectType: 'user',
                subjectId: (string) $user->id,
            );

            return $codes;
        });
    }

    /**
     * Verify a TOTP code monotonically (rejecting stale or repeated codes in the same step).
     */
    public function verifyTotp(User $user, string $code): bool
    {
        $google2fa = new Google2FA;

        return DB::transaction(function () use ($user, $code, $google2fa): bool {
            $cred = UserTotpCredential::query()
                ->where('user_id', $user->id)
                ->whereNotNull('confirmed_at')
                ->lockForUpdate()
                ->first();

            if (! $cred instanceof UserTotpCredential) {
                return false;
            }

            $secret = Crypt::decryptString($cred->secret_ciphertext);
            $step = $google2fa->verifyKeyNewer($secret, trim($code), $cred->last_accepted_step, 1);

            if ($step === false) {
                return false;
            }

            $cred->forceFill([
                'last_accepted_step' => is_int($step) ? $step : $google2fa->getTimestamp(),
            ])->save();

            return true;
        });
    }

    /**
     * Atomically redeem a single-use recovery code under row lock.
     */
    public function redeemRecoveryCode(User $user, string $rawCode): bool
    {
        $normalized = strtoupper(trim($rawCode));

        return DB::transaction(function () use ($user, $normalized): bool {
            $codes = RecoveryCode::query()
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->lockForUpdate()
                ->get();

            foreach ($codes as $row) {
                if (Hash::check($normalized, $row->code_hash)) {
                    $row->forceFill(['used_at' => now()])->save();

                    $this->audit->record(
                        action: 'mfa.recovery_code_used',
                        outcome: 'success',
                        actor: $user,
                        subjectType: 'user',
                        subjectId: (string) $user->id,
                    );

                    return true;
                }
            }

            return false;
        });
    }

    /**
     * Rotate recovery codes transactionally.
     *
     * @return list<string>
     */
    public function rotateRecoveryCodes(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            if (! $user->hasEnrolledTotp()) {
                throw ValidationException::withMessages(['totp' => ['TOTP must be enrolled first.']]);
            }

            $codes = $this->replaceRecoveryCodes($user);

            $this->audit->record(
                action: 'mfa.recovery_codes_rotated',
                outcome: 'success',
                actor: $user,
                subjectType: 'user',
                subjectId: (string) $user->id,
            );

            return $codes;
        });
    }

    /**
     * Disable TOTP for a non-admin user (admins must retain MFA; last-admin factor protected).
     */
    public function disable(User $user): void
    {
        if ($user->role === UserRole::Admin->value) {
            throw new ApiException(409, 'state_conflict', 'Admin accounts must keep TOTP MFA enabled.');
        }

        DB::transaction(function () use ($user): void {
            UserTotpCredential::query()->where('user_id', $user->id)->delete();
            RecoveryCode::query()->where('user_id', $user->id)->delete();

            $this->audit->record(
                action: 'mfa.totp_disabled',
                outcome: 'success',
                actor: $user,
                subjectType: 'user',
                subjectId: (string) $user->id,
            );
        });
    }

    /**
     * @return list<string>
     */
    private function replaceRecoveryCodes(User $user): array
    {
        RecoveryCode::query()->where('user_id', $user->id)->delete();

        $plaintext = [];
        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $code = strtoupper(Str::random(4).'-'.Str::random(4));
            $plaintext[] = $code;

            RecoveryCode::query()->create([
                'user_id' => $user->id,
                'code_hash' => Hash::make($code),
            ]);
        }

        return $plaintext;
    }
}
