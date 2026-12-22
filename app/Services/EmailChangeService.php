<?php

namespace App\Services;

use App\Models\AuthChallenge;
use App\Models\User;
use App\Notifications\EmailChangedNoticeNotification;
use App\Notifications\EmailChangeOtpNotification;
use App\Support\Api\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class EmailChangeService
{
    public const PURPOSE = 'email_change_otp';

    public function __construct(
        private readonly EmailOtpService $otpService,
        private readonly AuditService $audit,
        private readonly DemoInboxService $demoInbox,
    ) {}

    /**
     * Start a session-bound email change challenge without disclosing email availability.
     *
     * @return array{challenge_id: string, expires_at: string}
     */
    public function start(Request $request, User $user, string $rawNewEmail): array
    {
        $normalized = User::normalizeEmail($rawNewEmail);
        $challengeUuid = (string) Str::uuid();
        $expiresAt = now()->addMinutes(EmailOtpService::TTL_MINUTES);
        $sessionFingerprint = $this->otpService->sessionFingerprint($request);

        $isAvailable = $normalized !== $user->email_normalized
            && ! User::query()->where('email_normalized', $normalized)->exists();

        if ($isAvailable) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $verifier = $this->otpService->computeVerifier(self::PURPOSE, $challengeUuid, $code);

            DB::transaction(function () use ($user, $challengeUuid, $sessionFingerprint, $normalized, $verifier, $expiresAt): void {
                AuthChallenge::query()
                    ->where('user_id', $user->id)
                    ->where('purpose', self::PURPOSE)
                    ->whereNull('consumed_at')
                    ->update(['consumed_at' => now()]);

                AuthChallenge::query()->create([
                    'purpose' => self::PURPOSE,
                    'challenge' => $challengeUuid,
                    'user_id' => $user->id,
                    'session_fingerprint' => $sessionFingerprint,
                    'new_email_ciphertext' => Crypt::encryptString($normalized),
                    'verifier' => $verifier,
                    'attempts' => 0,
                    'expires_at' => $expiresAt,
                ]);
            });

            Notification::route('mail', $normalized)->notify(new EmailChangeOtpNotification($code));
            $this->demoInbox->capture($normalized, 'Confirm email change', $code);
        }

        return [
            'challenge_id' => $challengeUuid,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * Confirm email change atomically with concurrency-safe uniqueness enforcement and old-email notice.
     */
    public function confirm(Request $request, User $user, string $challengeUuid, string $code): void
    {
        $sessionFingerprint = $this->otpService->sessionFingerprint($request);
        $trimmedCode = trim($code);

        try {
            $result = DB::transaction(function () use ($user, $challengeUuid, $sessionFingerprint, $trimmedCode): array {
                $challenge = AuthChallenge::query()
                    ->where('challenge', $challengeUuid)
                    ->where('purpose', self::PURPOSE)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $challenge instanceof AuthChallenge
                    || $challenge->consumed_at !== null
                    || Carbon::parse($challenge->expires_at)->isPast()
                    || $challenge->attempts >= EmailOtpService::MAX_ATTEMPTS
                    || ! hash_equals($challenge->session_fingerprint, $sessionFingerprint)
                    || ! is_string($challenge->new_email_ciphertext)
                ) {
                    return ['ok' => false, 'old_email' => null, 'new_email' => null];
                }

                $expectedVerifier = $this->otpService->computeVerifier(self::PURPOSE, $challengeUuid, $trimmedCode);
                if (! is_string($challenge->verifier) || ! hash_equals($challenge->verifier, $expectedVerifier)) {
                    $newAttempts = $challenge->attempts + 1;
                    $challenge->forceFill([
                        'attempts' => $newAttempts,
                        'consumed_at' => $newAttempts >= EmailOtpService::MAX_ATTEMPTS ? now() : null,
                    ])->save();

                    return ['ok' => false, 'old_email' => null, 'new_email' => null];
                }

                $newEmail = Crypt::decryptString($challenge->new_email_ciphertext);

                $conflict = User::query()
                    ->where('email_normalized', $newEmail)
                    ->where('id', '!=', $user->id)
                    ->lockForUpdate()
                    ->exists();

                if ($conflict) {
                    $challenge->forceFill(['consumed_at' => now()])->save();

                    return ['ok' => false, 'old_email' => null, 'new_email' => null];
                }

                $oldEmail = $user->email;

                $challenge->forceFill(['consumed_at' => now()])->save();
                $user->forceFill([
                    'email' => $newEmail,
                    'email_normalized' => $newEmail,
                    'email_verified_at' => now(),
                ])->save();

                $this->audit->record(
                    action: 'profile.email_changed',
                    outcome: 'success',
                    actor: $user,
                    subjectType: 'user',
                    subjectId: (string) $user->id,
                );

                return ['ok' => true, 'old_email' => $oldEmail, 'new_email' => $newEmail];
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiException(422, 'challenge_invalid', 'The email change challenge is invalid or expired.');
        }

        if (! $result['ok']) {
            throw new ApiException(422, 'challenge_invalid', 'The email change challenge is invalid or expired.');
        }

        Notification::route('mail', (string) $result['old_email'])
            ->notify(new EmailChangedNoticeNotification((string) $result['new_email']));
    }
}
