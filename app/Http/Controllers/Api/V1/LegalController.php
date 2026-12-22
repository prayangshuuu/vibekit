<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LegalDocumentVersion;
use App\Models\User;
use App\Services\LegalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class LegalController extends Controller
{
    public function index(LegalService $legal): JsonResponse
    {
        $current = $legal->currentPublishedBySlug();

        $serialize = static function (?LegalDocumentVersion $version): ?array {
            if ($version === null) {
                return null;
            }

            return [
                'id' => (string) $version->id,
                'slug' => $version->document?->slug,
                'title' => $version->document?->title,
                'is_required' => (bool) ($version->document->is_required ?? true),
                'version' => $version->version,
                'content' => $version->body_html,
                'published_at' => $version->published_at !== null
                    ? Carbon::parse($version->published_at)->toIso8601String()
                    : null,
            ];
        };

        return response()->json([
            'data' => [
                'terms' => $serialize($current->get('terms')),
                'privacy' => $serialize($current->get('privacy')),
                'documents' => $current->values()->map($serialize)->all(),
            ],
        ]);
    }

    public function accept(Request $request, LegalService $legal): Response
    {
        $validated = $request->validate([
            'terms_version' => ['sometimes', 'nullable', 'string', 'max:64'],
            'privacy_version' => ['sometimes', 'nullable', 'string', 'max:64'],
            'document_version_ids' => ['sometimes', 'array'],
            'document_version_ids.*' => ['integer'],
        ]);

        /** @var User $user */
        $user = $request->user();

        /** @var list<int> $versionIds */
        $versionIds = array_map('intval', $validated['document_version_ids'] ?? []);

        $legal->accept(
            user: $user,
            termsVersion: isset($validated['terms_version']) ? (string) $validated['terms_version'] : null,
            privacyVersion: isset($validated['privacy_version']) ? (string) $validated['privacy_version'] : null,
            versionIds: $versionIds,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->noContent();
    }
}
