<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ChangePasswordRequest;
use App\Http\Requests\Api\V1\ConfirmEmailChangeRequest;
use App\Http\Requests\Api\V1\StartEmailChangeRequest;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\Api\V1\ProfileResource;
use App\Models\Upload;
use App\Models\User;
use App\Services\AuditService;
use App\Services\EmailChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    /**
     * Update the authenticated user's profile name and/or avatar upload.
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();
        $updates = [];

        if (array_key_exists('name', $validated)) {
            $updates['name'] = trim((string) $validated['name']);
        }

        if (array_key_exists('avatar_upload_id', $validated)) {
            $avatarUploadId = $validated['avatar_upload_id'];
            if ($avatarUploadId === null) {
                $updates['avatar_upload_id'] = null;
            } else {
                $upload = Upload::query()->find((int) $avatarUploadId);
                if ($upload === null || $upload->owner_id !== $user->id || $upload->purpose !== 'avatar' || $upload->status !== 'ready') {
                    throw ValidationException::withMessages([
                        'avatar_upload_id' => ['Avatar upload must be a ready avatar upload owned by you.'],
                    ]);
                }
                $updates['avatar_upload_id'] = $upload->id;
            }
        }

        if ($updates !== []) {
            $user->forceFill($updates)->save();
            $user->refresh();
        }

        return response()->json([
            'data' => ProfileResource::make($user),
        ]);
    }

    /**
     * Start a session-bound email change challenge sent to the new address.
     */
    public function startEmailChange(StartEmailChangeRequest $request, EmailChangeService $emailChange): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();
        $receipt = $emailChange->start($request, $user, (string) $validated['email']);

        return response()->json(['data' => $receipt], 202);
    }

    /**
     * Confirm an email change challenge with the 6-digit code.
     */
    public function confirmEmailChange(ConfirmEmailChangeRequest $request, EmailChangeService $emailChange): Response
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();
        $emailChange->confirm($request, $user, (string) $validated['challenge_id'], (string) $validated['code']);

        return response()->noContent();
    }

    /**
     * Change the authenticated user's password with optional other-session revocation.
     */
    public function changePassword(ChangePasswordRequest $request, AuditService $audit): Response
    {
        $validated = $request->validated();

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
