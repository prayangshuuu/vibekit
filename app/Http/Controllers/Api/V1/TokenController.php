<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

class TokenController extends Controller
{
    /**
     * @var list<string>
     */
    public const SUPPORTED_ABILITIES = [
        'profile:read',
        'tickets:read',
        'tickets:write',
        'webhooks:read',
        'ai:read',
        'ai:run',
    ];

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $tokens = $user->tokens()->orderByDesc('id')->get();

        return response()->json([
            'data' => $tokens->map(fn (PersonalAccessToken $token): array => [
                'id' => (string) $token->id,
                'name' => $token->name,
                'abilities' => $token->abilities ?? [],
                'expires_at' => $token->expires_at !== null
                    ? Carbon::parse($token->expires_at)->toIso8601String()
                    : null,
                'last_used_at' => $token->last_used_at !== null
                    ? Carbon::parse($token->last_used_at)->toIso8601String()
                    : null,
                'created_at' => $token->created_at !== null
                    ? Carbon::parse($token->created_at)->toIso8601String()
                    : null,
            ])->all(),
        ]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        $maxExpiry = now()->addDays(365)->toIso8601String();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'abilities' => ['required', 'array', 'min:1', 'max:6'],
            'abilities.*' => ['required', 'string', Rule::in(self::SUPPORTED_ABILITIES)],
            'expires_at' => ['required', 'date', 'after:now', 'before_or_equal:'.$maxExpiry],
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var list<string> $abilities */
        $abilities = array_values(array_unique(array_map('strval', $validated['abilities'])));
        $expiresAt = Carbon::parse((string) $validated['expires_at']);

        $newToken = $user->createToken(
            name: trim((string) $validated['name']),
            abilities: $abilities,
            expiresAt: $expiresAt,
        );

        /** @var PersonalAccessToken $accessToken */
        $accessToken = $newToken->accessToken;

        $audit->record(
            action: 'token.created',
            outcome: 'success',
            actor: $user,
            subjectType: 'personal_access_token',
            subjectId: (string) $accessToken->id,
            metadata: ['abilities' => $abilities],
        );

        return response()->json([
            'data' => [
                'id' => (string) $accessToken->id,
                'name' => $accessToken->name,
                'abilities' => $accessToken->abilities ?? [],
                'expires_at' => $accessToken->expires_at !== null
                    ? Carbon::parse($accessToken->expires_at)->toIso8601String()
                    : null,
                'created_at' => $accessToken->created_at !== null
                    ? Carbon::parse($accessToken->created_at)->toIso8601String()
                    : null,
                'token' => $newToken->plainTextToken,
            ],
        ], 201);
    }

    public function destroy(Request $request, int $token, AuditService $audit): Response
    {
        /** @var User $user */
        $user = $request->user();

        $record = $user->tokens()->whereKey($token)->first();
        if ($record === null) {
            abort(404);
        }

        $record->delete();

        $audit->record(
            action: 'token.revoked',
            outcome: 'success',
            actor: $user,
            subjectType: 'personal_access_token',
            subjectId: (string) $token,
        );

        return response()->noContent();
    }
}
