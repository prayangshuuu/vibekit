<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OAuthService;
use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TotpController extends Controller
{
    public function show(Request $request, OAuthService $oauth): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('security/mfa', [
            'totpEnabled' => $user->hasEnrolledTotp(),
            'enrollment' => $request->session()->get('totp_enrollment'),
            'connections' => $oauth->connectionsFor($user),
            'recoveryCodes' => $request->session()->get('totp_recovery_codes'),
        ]);
    }

    public function begin(Request $request, TotpService $totp): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $enrollment = $totp->beginEnrollment($user);

        return redirect()->route('security.mfa')->with('totp_enrollment', $enrollment);
    }

    public function confirm(Request $request, TotpService $totp): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $codes = $totp->confirmEnrollment($user, (string) $validated['code']);

        return redirect()->route('security.mfa')
            ->with('totp_recovery_codes', $codes)
            ->with('success', 'Two-factor authentication has been enabled.');
    }

    public function rotateRecovery(Request $request, TotpService $totp): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $codes = $totp->rotateRecoveryCodes($user);

        return redirect()->route('security.mfa')
            ->with('totp_recovery_codes', $codes)
            ->with('success', 'Recovery codes have been rotated.');
    }

    public function disable(Request $request, TotpService $totp): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $totp->disable($user);

        return redirect()->route('security.mfa')
            ->with('success', 'Two-factor authentication has been disabled.');
    }
}
