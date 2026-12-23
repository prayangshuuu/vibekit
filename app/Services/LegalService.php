<?php

namespace App\Services;

use App\Models\LegalAcceptance;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LegalService
{
    public function __construct(private readonly AuditService $audit) {}

    public function sanitizeMarkdown(string $markdown): string
    {
        return trim((string) Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]));
    }

    /** The slug is part of the public link, so it is set once and survives a rename. */
    public function createDocument(string $title, bool $isRequired, User $actor): LegalDocument
    {
        $slug = Str::limit(Str::slug($title), 64, '');

        // "accept" is the page where users agree to documents.
        if ($slug === '' || $slug === 'accept' || LegalDocument::query()->where('slug', $slug)->exists()) {
            throw new ApiException(409, 'legal_title_unavailable', 'This title cannot be used for a public link, or is already taken.');
        }

        return DB::transaction(function () use ($title, $isRequired, $slug, $actor): LegalDocument {
            $document = LegalDocument::query()->create(['slug' => $slug, 'title' => trim($title), 'is_required' => $isRequired]);
            $this->recordDocument('legal.document.created', $document, $actor);

            return $document;
        });
    }

    public function updateDocument(LegalDocument $document, string $title, bool $isRequired, User $actor): LegalDocument
    {
        return DB::transaction(function () use ($document, $title, $isRequired, $actor): LegalDocument {
            $document->update(['title' => trim($title), 'is_required' => $isRequired]);
            $this->recordDocument('legal.document.updated', $document, $actor);

            return $document;
        });
    }

    /** Published versions are the record of what users agreed to, so they can never be deleted. */
    public function deleteDocument(LegalDocument $document, User $actor): void
    {
        DB::transaction(function () use ($document, $actor): void {
            LegalDocument::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();

            if ($document->versions()->where('status', 'published')->exists()) {
                throw new ApiException(409, 'legal_document_published', 'This document has been published, so it has to be kept.');
            }

            $document->delete();
            $this->recordDocument('legal.document.deleted', $document, $actor);
        });
    }

    public function currentDraft(LegalDocument $document): ?LegalDocumentVersion
    {
        return $document->versions()->where('status', 'draft')->latest('id')->first();
    }

    /** Each document has at most one draft being worked on. */
    public function saveDraft(LegalDocument $document, string $version, string $markdown): LegalDocumentVersion
    {
        $draft = $this->currentDraft($document);

        if ($document->versions()->where('version', trim($version))->whereKeyNot($draft->id ?? 0)->exists()) {
            throw new ApiException(409, 'legal_version_exists', 'This version number is already used. Choose a new one.');
        }

        return $draft instanceof LegalDocumentVersion
            ? $this->updateDraft($draft, $markdown, $version)
            : $this->createDraft($document, $version, $markdown);
    }

    private function recordDocument(string $action, LegalDocument $document, User $actor): void
    {
        $this->audit->record(
            action: $action,
            outcome: 'success',
            actor: $actor,
            subjectType: 'legal_document',
            subjectId: (string) $document->id,
            metadata: ['title' => $document->title, 'is_required' => $document->is_required],
        );
    }

    public function createDraft(LegalDocument $document, string $version, string $markdown): LegalDocumentVersion
    {
        return LegalDocumentVersion::query()->create([
            'document_id' => $document->id,
            'version' => trim($version),
            'body_markdown' => $markdown,
            'body_html' => $this->sanitizeMarkdown($markdown),
            'status' => 'draft',
        ]);
    }

    public function updateDraft(LegalDocumentVersion $version, string $markdown, ?string $newVersion = null): LegalDocumentVersion
    {
        if ($version->status === 'published') {
            throw new ApiException(409, 'immutable_legal_version', 'Published legal versions are immutable.');
        }

        $version->forceFill([
            'version' => $newVersion !== null ? trim($newVersion) : $version->version,
            'body_markdown' => $markdown,
            'body_html' => $this->sanitizeMarkdown($markdown),
        ])->save();

        return $version;
    }

    public function publish(LegalDocumentVersion $version, User $actor, ?string $reason = null): LegalDocumentVersion
    {
        if ($version->status === 'published') {
            return $version;
        }

        DB::transaction(function () use ($version, $actor, $reason): void {
            $version->forceFill([
                'body_html' => $this->sanitizeMarkdown($version->body_markdown),
                'status' => 'published',
                'published_at' => now(),
                'published_by' => $actor->id,
            ])->save();

            $this->audit->record(
                action: 'legal.published',
                outcome: 'success',
                actor: $actor,
                subjectType: 'legal_document_version',
                subjectId: (string) $version->id,
                reason: $reason,
                metadata: [
                    'document_id' => $version->document_id,
                    'version' => $version->version,
                ],
            );
        });

        return $version->refresh();
    }

    /**
     * @return Collection<string, LegalDocumentVersion>
     */
    public function currentPublishedBySlug(): Collection
    {
        $versions = LegalDocumentVersion::query()
            ->with('document')
            ->where('status', 'published')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

        $result = collect();

        foreach ($versions as $version) {
            $slug = $version->document?->slug;
            if ($slug !== null && ! $result->has($slug)) {
                $result->put($slug, $version);
            }
        }

        return $result;
    }

    /**
     * @return Collection<int, LegalDocumentVersion>
     */
    public function currentRequiredVersions(): Collection
    {
        return $this->currentPublishedBySlug()
            ->filter(fn (LegalDocumentVersion $v): bool => $v->document !== null && $v->document->is_required)
            ->values();
    }

    public function hasAcceptedCurrent(User $user): bool
    {
        $required = $this->currentRequiredVersions();
        if ($required->isEmpty()) {
            return true;
        }

        $requiredIds = $required->pluck('id')->all();
        $acceptedCount = LegalAcceptance::query()
            ->where('user_id', $user->id)
            ->whereIn('document_version_id', $requiredIds)
            ->count();

        return $acceptedCount >= count($requiredIds);
    }

    /**
     * @param  list<int>  $versionIds
     */
    public function accept(
        User $user,
        ?string $termsVersion = null,
        ?string $privacyVersion = null,
        array $versionIds = [],
        ?string $ip = null,
        ?string $userAgent = null,
    ): void {
        $currentBySlug = $this->currentPublishedBySlug();
        $versionsToAccept = collect();

        if ($termsVersion !== null) {
            $currentTerms = $currentBySlug->get('terms');
            if ($currentTerms === null || $currentTerms->version !== $termsVersion) {
                throw new ApiException(409, 'stale_legal_version', 'Terms version is outdated or not published.');
            }
            $versionsToAccept->push($currentTerms);
        }

        if ($privacyVersion !== null) {
            $currentPrivacy = $currentBySlug->get('privacy');
            if ($currentPrivacy === null || $currentPrivacy->version !== $privacyVersion) {
                throw new ApiException(409, 'stale_legal_version', 'Privacy version is outdated or not published.');
            }
            $versionsToAccept->push($currentPrivacy);
        }

        foreach ($versionIds as $id) {
            $ver = LegalDocumentVersion::query()->with('document')->find($id);
            if ($ver === null || $ver->status !== 'published') {
                throw new ApiException(409, 'stale_legal_version', 'Legal version is not published.');
            }
            $slug = $ver->document?->slug;
            $latestForSlug = $slug !== null ? $currentBySlug->get($slug) : null;
            if ($latestForSlug !== null && $latestForSlug->id !== $ver->id) {
                throw new ApiException(409, 'stale_legal_version', 'Legal version is outdated.');
            }
            $versionsToAccept->push($ver);
        }

        if ($versionsToAccept->isEmpty()) {
            $versionsToAccept = $this->currentRequiredVersions();
        }

        DB::transaction(function () use ($user, $versionsToAccept, $ip, $userAgent): void {
            foreach ($versionsToAccept->unique('id') as $ver) {
                LegalAcceptance::query()->updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'document_version_id' => $ver->id,
                    ],
                    [
                        'accepted_at' => now(),
                        'ip_address' => $ip,
                        'user_agent' => $userAgent !== null ? Str::limit($userAgent, 500, '') : null,
                    ],
                );
            }

            $this->audit->record(
                action: 'legal.accepted',
                outcome: 'success',
                actor: $user,
                subjectType: 'user',
                subjectId: (string) $user->id,
                metadata: [
                    'version_ids' => $versionsToAccept->pluck('id')->values()->all(),
                ],
            );
        });
    }
}
