<?php

namespace App\Http\Controllers;

use App\Models\LegalDocumentVersion;
use App\Models\User;
use App\Services\LegalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class LegalController extends Controller
{
    public function show(string $slug, LegalService $legal): Response
    {
        $version = $legal->currentPublishedBySlug()->get($slug);
        if ($version === null) {
            abort(404);
        }

        return Inertia::render('legal/show', [
            'document' => [
                'slug' => $version->document->slug ?? $slug,
                'title' => $version->document->title ?? ucfirst($slug),
                'version' => $version->version,
                'content' => $version->body_html,
                'published_at' => $version->published_at !== null
                    ? Carbon::parse($version->published_at)->toIso8601String()
                    : null,
            ],
        ]);
    }

    public function acceptForm(Request $request, LegalService $legal): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($legal->hasAcceptedCurrent($user)) {
            return redirect()->route('dashboard');
        }

        $documents = $legal->currentRequiredVersions()->map(fn (LegalDocumentVersion $v): array => [
            'id' => (string) $v->id,
            'slug' => $v->document?->slug,
            'title' => $v->document?->title,
            'version' => $v->version,
            'content' => $v->body_html,
        ])->values()->all();

        return Inertia::render('legal/accept', [
            'documents' => $documents,
        ]);
    }

    public function accept(Request $request, LegalService $legal): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $legal->accept(
            user: $user,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return redirect()->intended(route('dashboard'));
    }
}
