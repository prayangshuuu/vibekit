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

    public function publish(LegalDocumentVersion $version, User $actor): LegalDocumentVersion
    {
        if ($version->status === 'published') {
            return $version;
        }

        DB::transaction(function () use ($version, $actor): void {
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
        $documents = LegalDocument::query()->get();
        $result = collect();

        foreach ($documents as $doc) {
            $latest = LegalDocumentVersion::query()
                ->where('document_id', $doc->id)
                ->where('status', 'published')
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->first();

            if ($latest !== null) {
                $latest->setRelation('document', $doc);
                $result->put($doc->slug, $latest);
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
