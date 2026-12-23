<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RenamePasskeyRequest;
use App\Http\Resources\Api\V1\PasskeyResource;
use App\Models\Passkey;
use App\Models\User;
use App\Services\PasskeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PasskeyController extends Controller
{
    /**
     * List the authenticated user's registered passkeys.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $rows = $user->passkeys()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => PasskeyResource::collection($rows)]);
    }

    /**
     * Rename a registered passkey.
     */
    public function update(RenamePasskeyRequest $request, int $passkeyId, PasskeyService $passkeys): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $passkey = Passkey::query()->findOrFail($passkeyId);

        $validated = $request->validated();

        $updated = $passkeys->rename($user, $passkey, (string) $validated['name']);

        return response()->json([
            'data' => PasskeyResource::make($updated),
        ]);
    }

    /**
     * Revoke a registered passkey.
     */
    public function destroy(Request $request, int $passkeyId, PasskeyService $passkeys): Response
    {
        /** @var User $user */
        $user = $request->user();
        $passkey = Passkey::query()->findOrFail($passkeyId);

        $passkeys->revoke($user, $passkey);

        return response()->noContent();
    }
}
