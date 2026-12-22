<?php

namespace App\Services;

use App\Models\AuthChallenge;
use App\Models\User;
use App\Notifications\LoginOtpNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmailOtpService
{
    public const PURPOSE_LOGIN = 'login_otp';

    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_DELAY_SECONDS = 60;

    public function __construct(
        private readonly DemoInboxService $demoInbox,
        private readonly LoginLockoutService $lockout,
        private readonly SignInEventService $signInEvents,
    ) {}

    /**
     * Issue a session-bound 6-digit OTP for a verified active user.
     * Always returns a generic challenge UUID (without revealing account existence).
     */
    public function issueLoginOtp(Request $request, string $email): string
    {
        $normalized = User::normalizeEmail($email);
        $this->lockout->ensureNotLocked($request, $normalized);

        $sessionFingerprint = $this->sessionFingerprint($request);
        $resendKey = 'vibekit.otp.resend.'.hash('sha256', $sessionFingerprint.'|'.$normalized);

        if (Cache::has($resendKey)) {
            throw ValidationException::withMessages([
                'email' => ['Please wait 60 seconds before requesting another code.'],
            ]);
        }

        Cache::put($resendKey, true, self::RESEND_DELAY_SECONDS);

        $challengeUuid = (string) Str::uuid();
        $user = User::query()->where('email_normalized', $normalized)->first();

        if (! $user instanceof User || ! $user->isActive() || ! $user->hasVerifiedEmail()) {
            return $challengeUuid;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $verifier = $this->computeVerifier(self::PURPOSE_LOGIN, $challengeUuid, $code);

        DB::transaction(function () use ($user, $challengeUuid, $sessionFingerprint, $verifier): void {
            // Invalidate any prior unconsumed login OTPs for this user/session
            AuthChallenge::query()
                ->where('user_id', $user->id)
                ->where('purpose', self::PURPOSE_LOGIN)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            AuthChallenge::query()->create([
                'purpose' => self::PURPOSE_LOGIN,
                'challenge' => $challengeUuid,
                'user_id' => $user->id,
                'session_fingerprint' => $sessionFingerprint,
                'verifier' => $verifier,
                'attempts' => 0,
                'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            ]);
        });

        $user->notify(new LoginOtpNotification($code));
        $this->demoInbox->capture($user->email, 'Sign-in OTP', $code);

        return $challengeUuid;
    }

    /**
     * Atomically verify a session-bound login OTP and return the authenticated user.
     */
    public function verifyLoginOtp(Request $request, string $challengeUuid, string $code): User
    {
        $sessionFingerprint = $this->sessionFingerprint($request);
        $trimmedCode = trim($code);

        $result = DB::transaction(function () use ($challengeUuid, $sessionFingerprint, $trimmedCode, $request): array {
            $challenge = AuthChallenge::query()
                ->where('challenge', $challengeUuid)
                ->where('purpose', self::PURPOSE_LOGIN)
                ->lockForUpdate()
                ->first();

            if (! $challenge instanceof AuthChallenge) {
                return ['ok' => false, 'reason' => 'invalid_or_expired', 'user' => null];
            }

            if (
                $challenge->consumed_at !== null
                || Carbon::parse($challenge->expires_at)->isPast()
                || $challenge->attempts >= self::MAX_ATTEMPTS
                || ! hash_equals($challenge->session_fingerprint, $sessionFingerprint)
            ) {
                return ['ok' => false, 'reason' => 'invalid_or_expired', 'user' => $challenge->user];
            }

            $user = $challenge->user;
            if (! $user instanceof User || ! $user->isActive() || ! $user->hasVerifiedEmail()) {
                return ['ok' => false, 'reason' => 'account_unavailable', 'user' => null];
            }

            $this->lockout->ensureNotLocked($request, $user->email_normalized);

            $expectedVerifier = $this->computeVerifier(self::PURPOSE_LOGIN, $challengeUuid, $trimmedCode);
            if (! is_string($challenge->verifier) || ! hash_equals($challenge->verifier, $expectedVerifier)) {
                $newAttempts = $challenge->attempts + 1;
                $challenge->forceFill([
                    'attempts' => $newAttempts,
                    'consumed_at' => $newAttempts >= self::MAX_ATTEMPTS ? now() : null,
                ])->save();

                return ['ok' => false, 'reason' => 'code_mismatch', 'user' => $user];
            }

            $challenge->forceFill(['consumed_at' => now()])->save();

            return ['ok' => true, 'reason' => null, 'user' => $user];
        });

        if (! $result['ok']) {
            $failedUser = $result['user'];
            if ($failedUser instanceof User) {
                $locked = $this->lockout->recordFailure($request, $failedUser->email_normalized);
                $this->signInEvents->record(
                    $request,
                    $failedUser,
                    'email_otp',
                    $locked ? 'locked' : 'failed',
                    (string) $result['reason'],
                );
            } else {
                $this->lockout->recordFailure($request, 'unknown');
            }

            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid or has expired.'],
            ]);
        }

        /** @var User $verifiedUser */
        $verifiedUser = $result['user'];
        $this->lockout->clear($request, $verifiedUser->email_normalized);

        return $verifiedUser;
    }

    public function sessionFingerprint(Request $request): string
    {
        $token = $request->session()->get('vibekit_session_token');
        if (! is_string($token) || $token === '') {
            $token = (string) Str::uuid();
            $request->session()->put('vibekit_session_token', $token);
        }

        return hash_hmac('sha256', $token, (string) config('app.key'));
    }

    public function computeVerifier(string $purpose, string $challengeUuid, string $code): string
    {
        $key = (string) (config('vibekit.otp_verifier_key') ?: config('app.key'));

        return hash_hmac('sha256', "{$purpose}|{$challengeUuid}|{$code}", $key);
    }
}
