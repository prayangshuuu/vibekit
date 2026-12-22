<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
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
            ->get()
            ->map(fn (Passkey $p): array => [
                'id' => (string) $p->id,
                'name' => $p->name,
                'created_at' => $p->created_at?->toIso8601String(),
                'last_used_at' => $p->last_used_at?->toIso8601String(),
            ])
            ->values();

        return response()->json(['data' => $rows]);
    }

    /**
     * Rename a registered passkey.
     */
    public function update(Request $request, int $passkeyId, PasskeyService $passkeys): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $passkey = Passkey::query()->findOrFail($passkeyId);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $updated = $passkeys->rename($user, $passkey, (string) $validated['name']);

        return response()->json([
            'data' => [
                'id' => (string) $updated->id,
                'name' => $updated->name,
                'created_at' => $updated->created_at?->toIso8601String(),
                'last_used_at' => $updated->last_used_at?->toIso8601String(),
            ],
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
