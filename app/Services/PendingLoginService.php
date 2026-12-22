<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PendingLoginService
{
    public function __construct(
        private readonly SessionMetadataService $sessionMetadata,
        private readonly SignInEventService $signInEvents,
    ) {}

    /**
     * Converge password, OTP, OAuth, and passkey sign-ins onto a unified MFA seam.
     */
    public function completeOrChallenge(Request $request, User $user, string $method, bool $remember = false): RedirectResponse
    {
        if ($user->hasEnrolledTotp()) {
            $request->session()->regenerate();
            $request->session()->put([
                'login.id' => $user->id,
                'login.method' => $method,
                'login.remember' => $remember,
                'login.expires_at' => now()->addMinutes(5)->timestamp,
            ]);

            $this->signInEvents->record($request, $user, $method, 'mfa_pending');

            return redirect('/two-factor-challenge');
        }

        $request->session()->regenerate();
        Auth::guard('web')->login($user, $remember);

        $this->sessionMetadata->recordLogin($request, $user, $method);
        $this->signInEvents->record($request, $user, $method, 'succeeded');

        $target = $user->role === UserRole::Admin->value ? '/admin' : '/dashboard';

        return redirect()->intended($target);
    }
}
