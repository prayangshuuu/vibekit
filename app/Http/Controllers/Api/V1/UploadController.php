<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Models\User;
use App\Services\UploadService;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

class UploadController extends Controller
{
    public function store(Request $request, UploadService $uploads): JsonResponse
    {
        $validated = $request->validate([
            'purpose' => ['required', 'string', 'max:64'],
            'file' => ['required', 'file'],
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $upload = $uploads->store($user, (string) $validated['purpose'], $file);

        return response()->json([
            'data' => $this->serializeUpload($upload, $uploads),
        ], 201);
    }

    public function show(Request $request, Upload $upload, UploadService $uploads): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($upload->owner_id !== $user->id && ! $user->isAdmin()) {
            throw new ApiException(403, 'forbidden', 'You do not have permission to access this upload.');
        }

        return response()->json([
            'data' => $this->serializeUpload($upload, $uploads),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUpload(Upload $upload, UploadService $uploads): array
    {
        return [
            'id' => (string) $upload->id,
            'purpose' => $upload->purpose,
            'file_name' => $upload->file_name,
            'detected_mime' => $upload->detected_mime,
            'byte_size' => $upload->byte_size,
            'status' => $upload->status,
            'download_url' => $upload->status === 'ready' ? $uploads->signedDownloadUrl($upload) : null,
            'expires_at' => $upload->expires_at !== null
                ? Carbon::parse($upload->expires_at)->toIso8601String()
                : null,
        ];
    }
}
