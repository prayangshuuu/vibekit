<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class LoginLockoutService
{
    private const MAX_ATTEMPTS = 5;

    private const LOCKOUT_SECONDS = 900; // 15 minutes

    public function ensureNotLocked(Request $request, string $normalizedEmail): void
    {
        if ($this->isLocked($request, $normalizedEmail)) {
            throw ValidationException::withMessages([
                'email' => ['Too many failed sign-in attempts. Please try again in 15 minutes.'],
            ]);
        }
    }

    public function isLocked(Request $request, string $normalizedEmail): bool
    {
        return Cache::has($this->lockKey('account', $normalizedEmail))
            || Cache::has($this->lockKey('ip', (string) $request->ip()));
    }

    public function recordFailure(Request $request, string $normalizedEmail): bool
    {
        $accountLocked = $this->incrementAndMaybeLock('account', $normalizedEmail);
        $ipLocked = $this->incrementAndMaybeLock('ip', (string) $request->ip());

        return $accountLocked || $ipLocked;
    }

    public function clear(Request $request, string $normalizedEmail): void
    {
        Cache::forget($this->countKey('account', $normalizedEmail));
        Cache::forget($this->lockKey('account', $normalizedEmail));
        Cache::forget($this->countKey('ip', (string) $request->ip()));
    }

    private function incrementAndMaybeLock(string $scope, string $identifier): bool
    {
        $countKey = $this->countKey($scope, $identifier);
        $attempts = (int) Cache::get($countKey, 0) + 1;
        Cache::put($countKey, $attempts, self::LOCKOUT_SECONDS);

        if ($attempts >= self::MAX_ATTEMPTS) {
            Cache::put($this->lockKey($scope, $identifier), true, self::LOCKOUT_SECONDS);

            return true;
        }

        return false;
    }

    private function countKey(string $scope, string $identifier): string
    {
        return 'vibekit.lockout.count.'.$scope.'.'.hash('sha256', $identifier);
    }

    private function lockKey(string $scope, string $identifier): string
    {
        return 'vibekit.lockout.locked.'.$scope.'.'.hash('sha256', $identifier);
    }
}
