<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PasskeyService;
use App\Services\PendingLoginService;
use App\Services\SudoService;
use App\Services\TotpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PasskeyController extends Controller
{
    public function registrationOptions(Request $request, PasskeyService $passkeys): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $passkeys->beginRegistration($request, $user),
        ]);
    }

    public function register(Request $request, PasskeyService $passkeys): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:120'],
            'credential' => ['required', 'string'],
        ]);

        $passkey = $passkeys->finishRegistration(
            $request,
            $user,
            (string) $validated['challenge_id'],
            (string) $validated['name'],
            (string) $validated['credential'],
        );

        return response()->json([
            'data' => [
                'id' => (string) $passkey->id,
                'name' => $passkey->name,
                'created_at' => $passkey->created_at?->toIso8601String(),
                'last_used_at' => $passkey->last_used_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function authenticationOptions(Request $request, PasskeyService $passkeys): JsonResponse
    {
        return response()->json([
            'data' => $passkeys->beginAuthentication($request),
        ]);
    }

    public function authenticate(
        Request $request,
        PasskeyService $passkeys,
        PendingLoginService $pendingLogin,
    ): RedirectResponse {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'credential' => ['required', 'string'],
        ]);

        $user = $passkeys->finishAuthentication(
            $request,
            (string) $validated['challenge_id'],
            (string) $validated['credential'],
        );

        return $pendingLogin->completeOrChallenge($request, $user, 'passkey');
    }

    public function sudoVerify(
        Request $request,
        PasskeyService $passkeys,
        SudoService $sudo,
        TotpService $totp,
    ): RedirectResponse {
        /** @var User $currentUser */
        $currentUser = $request->user();

        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'credential' => ['required', 'string'],
            'code' => ['nullable', 'string'],
        ]);

        $verifiedUser = $passkeys->finishAuthentication(
            $request,
            (string) $validated['challenge_id'],
            (string) $validated['credential'],
        );

        if ($verifiedUser->id !== $currentUser->id) {
            throw ValidationException::withMessages(['credential' => ['Passkey does not belong to the signed-in user.']]);
        }

        if ($currentUser->hasEnrolledTotp()) {
            $totpCode = (string) ($validated['code'] ?? '');
            if ($totpCode === '' || ! $totp->verifyTotp($currentUser, $totpCode)) {
                throw ValidationException::withMessages(['code' => ['A valid authenticator code is required.']]);
            }
        }

        $sudo->grant($request);

        return redirect()->intended('/dashboard');
    }
}
