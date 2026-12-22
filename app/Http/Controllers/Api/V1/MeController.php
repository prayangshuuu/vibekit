<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Models\User;
use App\Services\LegalService;
use App\Services\UploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class MeController extends Controller
{
    /**
     * Get the authenticated user's profile summary.
     */
    public function show(Request $request, LegalService $legal, UploadService $uploads): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $legalCurrent = $legal->hasAcceptedCurrent($user);

        if (! $legalCurrent) {
            return response()->json([
                'data' => [
                    'id' => (string) $user->getKey(),
                    'legal_current' => false,
                ],
            ]);
        }

        $avatarUrl = null;
        if ($user->avatar_upload_id !== null) {
            $avatarUpload = Upload::query()->find($user->avatar_upload_id);
            if ($avatarUpload !== null && $avatarUpload->status === 'ready') {
                $avatarUrl = $uploads->signedDownloadUrl($avatarUpload);
            }
        }

        return response()->json([
            'data' => [
                'id' => (string) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at !== null
                    ? Carbon::parse($user->email_verified_at)->toIso8601String()
                    : null,
                'avatar_url' => $avatarUrl,
                'role' => $user->role,
                'legal_current' => true,
            ],
        ]);
    }
}
