<?php

namespace App\Services;

use App\Models\KbDocument;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Lets admins manage the documents that AI answers can draw on. Indexing itself is done by KbIngestionService.
 */
class KbDocumentService
{
    /** About 130 pieces to index, which fits well within one queued job. */
    public const MAX_CHARS = 200_000;

    public function __construct(
        private readonly KbIngestionService $ingestion,
        private readonly RuntimeSettingsService $settings,
        private readonly AuditService $audit,
    ) {}

    public function create(User $admin, string $title, bool $visible, string $text): KbDocument
    {
        $text = $this->cleanText($text);

        return DB::transaction(function () use ($admin, $title, $visible, $text): KbDocument {
            $document = KbDocument::query()->create(['title' => trim($title), 'visibility' => $visible ? 'global' : 'hidden']);
            $this->record('kb.document.created', $document, $admin);
            $this->ingestion->ingestText($document, $text, actor: $admin);

            return $document;
        });
    }

    public function update(User $admin, KbDocument $document, string $title, bool $visible): KbDocument
    {
        return DB::transaction(function () use ($admin, $document, $title, $visible): KbDocument {
            $document->update([
                'title' => trim($title),
                'visibility' => match (true) {
                    ! $visible => 'hidden',
                    $document->visibility !== 'hidden' => $document->visibility,
                    // It may have been private before, so do not open it to everyone.
                    default => $document->owner_id !== null ? 'private' : 'global',
                },
            ]);
            $this->record('kb.document.updated', $document, $admin);

            return $document;
        });
    }

    /** The current text stays in use until the new one is indexed. */
    public function replaceText(User $admin, KbDocument $document, string $text): void
    {
        $this->ingestion->ingestText($document, $this->cleanText($text), actor: $admin);
    }

    public function delete(User $admin, KbDocument $document): void
    {
        DB::transaction(function () use ($admin, $document): void {
            $document->delete();
            $this->record('kb.document.deleted', $document, $admin);
        });
    }

    private function cleanText(string $text): string
    {
        // Indexing sends the text to Gemini, which an admin has switched off or not set up yet.
        if (! $this->settings->flag('flag_ai_enabled')) {
            throw new ApiException(409, 'feature_disabled', 'Switch AI on in App settings first. Documents are indexed with Gemini.');
        }

        // PostgreSQL cannot store invalid UTF-8 or null bytes.
        if (! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            throw new ApiException(422, 'invalid_text', 'This is not a plain text file. Save it as UTF-8 text or Markdown and try again.');
        }

        $text = trim($text);
        if ($text === '' || mb_strlen($text) > self::MAX_CHARS) {
            throw new ApiException(422, 'invalid_text', 'Enter between 1 and '.number_format(self::MAX_CHARS).' characters of text. Split longer documents.');
        }

        return $text;
    }

    private function record(string $action, KbDocument $document, User $admin): void
    {
        $this->audit->record(
            action: $action,
            outcome: 'success',
            actor: $admin,
            subjectType: 'kb_document',
            subjectId: (string) $document->id,
            metadata: ['title' => $document->title, 'visibility' => $document->visibility],
        );
    }
}
