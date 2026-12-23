<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserExport;
use App\Services\PrivacyService;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrivacyController extends Controller
{
    public function indexExports(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $exports = UserExport::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $exports->map(fn (UserExport $e): array => $this->serializeExport($e))->all(),
        ]);
    }

    public function storeExport(Request $request, PrivacyService $privacy): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $export = $privacy->requestExport($user);

        return response()->json([
            'data' => $this->serializeExport($export),
        ], 202);
    }

    public function downloadExport(Request $request, UserExport $export): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($export->user_id !== $user->id) {
            abort(404);
        }

        if ($export->status === 'pending') {
            throw new ApiException(409, 'export_pending', 'Export is not ready yet.');
        }

        if ($export->status !== 'ready' || $export->object_key === null || ($export->expires_at !== null && $export->expires_at->isPast())) {
            abort(404, 'Export has expired or is unavailable.');
        }

        if (! Storage::disk($export->disk)->exists($export->object_key)) {
            abort(404);
        }

        return Storage::disk($export->disk)->download($export->object_key, "personal-data-export-{$export->id}.json", [
            'Content-Type' => 'application/json',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function requestDeletion(Request $request, PrivacyService $privacy): Response
    {
        $validated = $request->validate([
            'confirmation' => ['required', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $privacy->requestDeletion($user, (string) $validated['confirmation']);

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeExport(UserExport $e): array
    {
        return [
            'id' => (string) $e->id,
            'status' => $e->status,
            'created_at' => $e->created_at !== null
                ? Carbon::parse($e->created_at)->toIso8601String()
                : null,
            'expires_at' => $e->expires_at !== null
                ? Carbon::parse($e->expires_at)->toIso8601String()
                : null,
        ];
    }
}
