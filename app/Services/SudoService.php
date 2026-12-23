<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class SudoService
{
    public const TTL_MINUTES = 10;

    public function __construct(private readonly TotpService $totp) {}

    public function isActive(Request $request): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $sudoAt = $request->session()->get('sudo_at');
        if (! is_string($sudoAt) || $sudoAt === '') {
            return false;
        }

        $ttlMinutes = max(1, (int) config('vibekit.auth.sudo_ttl_minutes', self::TTL_MINUTES));

        return Carbon::parse($sudoAt)->gt(now()->subMinutes($ttlMinutes));
    }

    public function confirmWithPassword(Request $request, User $user, string $password, ?string $totpCode = null): void
    {
        if (! is_string($user->password) || $user->password === '' || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => ['The provided password is incorrect.']]);
        }

        if ($user->hasEnrolledTotp()) {
            if (! is_string($totpCode) || trim($totpCode) === '' || ! $this->totp->verifyTotp($user, $totpCode)) {
                throw ValidationException::withMessages(['code' => ['A valid authenticator code is required.']]);
            }
        }

        $this->grant($request);
    }

    public function grant(Request $request): void
    {
        $now = now();
        $request->session()->put('sudo_at', $now->toIso8601String());

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('id', $request->session()->getId())
                ->update(['sudo_at' => $now]);
        }
    }

    public function clear(Request $request): void
    {
        $request->session()->forget('sudo_at');

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('id', $request->session()->getId())
                ->update(['sudo_at' => null]);
        }
    }
}
