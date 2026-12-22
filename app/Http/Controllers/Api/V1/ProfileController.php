<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Fortify\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use App\Services\EmailChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    use PasswordValidationRules;

    /**
     * Update the authenticated user's profile name.
     */
    public function update(Request $request): JsonResponse
    {
        $allowed = ['name'];
        $unknown = array_diff(array_keys($request->all()), $allowed);
        if ($unknown !== []) {
            $request->validate(['name' => ['prohibited']]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['name' => trim((string) $validated['name'])])->save();

        return response()->json([
            'data' => [
                'id' => (string) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at !== null
                    ? Carbon::parse($user->email_verified_at)->toIso8601String()
                    : null,
                'avatar_url' => null,
                'role' => $user->role,
                'legal_current' => true,
            ],
        ]);
    }

    /**
     * Start a session-bound email change challenge sent to the new address.
     */
    public function startEmailChange(Request $request, EmailChangeService $emailChange): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $receipt = $emailChange->start($request, $user, (string) $validated['email']);

        return response()->json(['data' => $receipt], 202);
    }

    /**
     * Confirm an email change challenge with the 6-digit code.
     */
    public function confirmEmailChange(Request $request, EmailChangeService $emailChange): Response
    {
        $validated = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'size:6'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $emailChange->confirm($request, $user, (string) $validated['challenge_id'], (string) $validated['code']);

        return response()->noContent();
    }

    /**
     * Change the authenticated user's password with optional other-session revocation.
     */
    public function changePassword(Request $request, AuditService $audit): Response
    {
        $validated = $request->validate([
            'password' => $this->passwordRules(),
            'revoke_other_sessions' => ['sometimes', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make((string) $validated['password']),
            'reset_required_at' => null,
        ])->save();

        if ((bool) ($validated['revoke_other_sessions'] ?? false)) {
            $user->increment('auth_revision');
            $user->refresh();

            $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;
            if ($request->hasSession()) {
                $request->session()->put('auth_revision', $user->auth_revision);
            }

            if ($currentSessionId !== null) {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $currentSessionId)
                    ->delete();

                DB::table(config('session.table', 'sessions'))
                    ->where('id', $currentSessionId)
                    ->update(['auth_revision' => $user->auth_revision]);
            }

            $user->tokens()->delete();
        }

        $audit->record(
            action: 'profile.password_changed',
            outcome: 'success',
            actor: $user,
            subjectType: 'user',
            subjectId: (string) $user->id,
            metadata: ['revoked_others' => (bool) ($validated['revoke_other_sessions'] ?? false)],
        );

        return response()->noContent();
    }
}
