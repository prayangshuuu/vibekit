<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SessionMetadataService;
use App\Services\SignInEventService;
use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TwoFactorChallengeController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if (! $this->hasValidPendingLogin($request)) {
            return redirect('/login');
        }

        return Inertia::render('auth/two-factor-challenge');
    }

    public function store(
        Request $request,
        TotpService $totp,
        SessionMetadataService $sessionMetadata,
        SignInEventService $signInEvents,
    ): RedirectResponse {
        if (! $this->hasValidPendingLogin($request)) {
            return redirect('/login');
        }

        $userId = (int) $request->session()->get('login.id');
        $method = (string) $request->session()->get('login.method', 'password');
        $remember = (bool) $request->session()->get('login.remember', false);

        $user = User::query()->find($userId);
        if (! $user instanceof User || ! $user->isActive()) {
            $request->session()->forget(['login.id', 'login.method', 'login.remember', 'login.expires_at']);

            return redirect('/login');
        }

        $code = $request->input('code');
        $recoveryCode = $request->input('recovery_code');

        $verified = false;
        if (is_string($code) && trim($code) !== '') {
            $verified = $totp->verifyTotp($user, $code);
        } elseif (is_string($recoveryCode) && trim($recoveryCode) !== '') {
            $verified = $totp->redeemRecoveryCode($user, $recoveryCode);
        }

        if (! $verified) {
            $signInEvents->record($request, $user, $method, 'failed', 'mfa_invalid');

            $attempts = (int) $request->session()->get('login.attempts', 0) + 1;
            $request->session()->put('login.attempts', $attempts);

            if ($attempts >= 5) {
                $request->session()->forget(['login.id', 'login.method', 'login.remember', 'login.expires_at', 'login.attempts']);

                return redirect('/login')->withErrors([
                    'email' => 'Too many invalid two-factor attempts. Please sign in again.',
                ]);
            }

            throw ValidationException::withMessages([
                'code' => ['The provided two-factor authentication code is invalid.'],
            ]);
        }

        $request->session()->forget(['login.id', 'login.method', 'login.remember', 'login.expires_at', 'login.attempts']);
        $request->session()->regenerate();
        Auth::guard('web')->login($user, $remember);

        $sessionMetadata->recordLogin($request, $user, $method);
        $signInEvents->record($request, $user, $method, 'succeeded');

        $target = $user->role === UserRole::Admin->value ? '/admin' : '/dashboard';

        return redirect()->intended($target);
    }

    private function hasValidPendingLogin(Request $request): bool
    {
        $userId = $request->session()->get('login.id');
        $expiresAt = (int) $request->session()->get('login.expires_at', 0);

        return $userId !== null && $expiresAt >= now()->timestamp;
    }
}
