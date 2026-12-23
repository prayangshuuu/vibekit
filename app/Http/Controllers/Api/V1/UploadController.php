<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Module;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUploadRequest;
use App\Http\Resources\Api\V1\UploadResource;
use App\Models\Upload;
use App\Models\User;
use App\Services\UploadService;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class UploadController extends Controller
{
    public function store(StoreUploadRequest $request, UploadService $uploads): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $upload = $uploads->store($user, (string) $validated['purpose'], $file);

        return response()->json([
            'data' => UploadResource::make($upload),
        ], 201);
    }

    public function show(Request $request, Upload $upload): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($upload->owner_id !== $user->id && ! $user->isAdmin()) {
            throw new ApiException(403, 'forbidden', 'You do not have permission to access this upload.');
        }

        if ($upload->purpose === 'ticket' && ! Module::Tickets->isOn()) {
            throw new ApiException(403, 'feature_disabled', 'Support tickets are currently disabled.');
        }

        return response()->json([
            'data' => UploadResource::make($upload),
        ]);
    }
}
