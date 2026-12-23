<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\EmailOtpService;
use App\Services\PendingLoginService;
use App\Services\TurnstileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailOtpController extends Controller
{
    public const GENERIC_ISSUANCE_MESSAGE = 'If an eligible verified account exists for that email, we have sent a sign-in code.';

    public function show(Request $request, TurnstileService $turnstile): Response
    {
        return Inertia::render('auth/otp-login', [
            'turnstileSiteKey' => $turnstile->siteKey(),
            'challengeId' => $request->session()->get('otp_challenge_id'),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function issue(
        Request $request,
        EmailOtpService $otpService,
        TurnstileService $turnstile,
    ): RedirectResponse {
        $turnstile->verifyIfEnabled($request, 'otp');

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $challengeId = $otpService->issueLoginOtp($request, (string) $validated['email']);

        $request->session()->put('otp_challenge_id', $challengeId);

        return redirect()->route('login.otp')->with('status', self::GENERIC_ISSUANCE_MESSAGE);
    }

    public function verify(
        Request $request,
        EmailOtpService $otpService,
        PendingLoginService $pendingLogin,
    ): RedirectResponse {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'size:6'],
        ]);

        $user = $otpService->verifyLoginOtp(
            $request,
            (string) $validated['challenge_id'],
            (string) $validated['code'],
        );

        $request->session()->forget('otp_challenge_id');

        return $pendingLogin->completeOrChallenge($request, $user, 'email_otp');
    }
}
