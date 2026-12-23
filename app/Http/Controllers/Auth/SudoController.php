<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SudoService;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SudoController extends Controller
{
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('auth/sudo', [
            'methods' => $this->factors($user),
        ]);
    }

    /**
     * Tells the identity dialog what this account can confirm with.
     */
    public function methods(Request $request, SudoService $sudo): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => [
            'confirmed' => $sudo->isActive($request),
            ...$this->factors($user),
        ]]);
    }

    /**
     * For accounts with nothing to confirm with, such as those created through Google or GitHub.
     * The reset page is only open to guests and ends every session, so sign out right away.
     */
    public function sendPasswordLink(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($this->factors($user)['password']) {
            throw new ApiException(409, 'state_conflict', 'This account already has a password.');
        }

        if (Password::broker()->sendResetLink(['email' => $user->email]) !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages(['email' => ['Please wait a minute before requesting another link.']]);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with('status', 'We emailed you a link to set a password. Open it, then sign in again.');
    }

    /**
     * @return array{password: bool, passkey: bool, totp: bool}
     */
    private function factors(User $user): array
    {
        return [
            'password' => is_string($user->password) && $user->password !== '',
            'passkey' => $user->passkeys()->exists(),
            'totp' => $user->hasEnrolledTotp(),
        ];
    }

    public function store(Request $request, SudoService $sudo): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'password' => ['required', 'string'],
            'code' => ['nullable', 'string'],
        ]);

        $sudo->confirmWithPassword(
            $request,
            $user,
            (string) $validated['password'],
            is_string($validated['code'] ?? null) ? $validated['code'] : null,
        );

        return redirect()->intended('/dashboard');
    }
}
