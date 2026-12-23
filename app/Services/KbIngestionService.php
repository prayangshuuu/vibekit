<?php

namespace App\Services;

use App\Contracts\GeminiClientInterface;
use App\Jobs\IngestKbRevisionJob;
use App\Models\KbChunk;
use App\Models\KbDocument;
use App\Models\KbDocumentRevision;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class KbIngestionService
{
    public const CHUNK_WORDS = 300;

    public const OVERLAP_WORDS = 45;

    public function __construct(
        private readonly GeminiClientInterface $gemini,
        private readonly AuditService $audit,
    ) {}

    public static function currentProfile(): string
    {
        $model = (string) config('services.gemini.embedding_model', 'gemini-embedding-001');
        $dims = (int) config('services.gemini.embedding_dimensions', 768);

        return "{$model}:{$dims}";
    }

    public function ingestFromUpload(KbDocument $document, Upload $upload, ?User $actor = null): KbDocumentRevision
    {
        if ($upload->status !== 'ready' || ! in_array($upload->detected_mime, ['text/plain', 'text/markdown'], true)) {
            throw ValidationException::withMessages(['upload_id' => ['Upload must be a ready plain text or Markdown file.']]);
        }

        $bytes = Storage::disk($upload->disk)->get($upload->object_key);
        if (! is_string($bytes) || trim($bytes) === '') {
            throw ValidationException::withMessages(['upload_id' => ['Uploaded document is empty.']]);
        }

        return $this->ingestText($document, $bytes, $upload, $actor);
    }

    public function ingestText(KbDocument $document, string $rawText, ?Upload $upload = null, ?User $actor = null): KbDocumentRevision
    {
        $clean = trim($rawText);
        $nextRevNumber = ((int) KbDocumentRevision::query()->where('document_id', $document->id)->max('revision_number')) + 1;

        $revision = KbDocumentRevision::query()->create([
            'document_id' => $document->id,
            'revision_number' => $nextRevNumber,
            'upload_id' => $upload?->id,
            'content_hash' => hash('sha256', $clean),
            'embedding_profile' => self::currentProfile(),
            'status' => 'pending',
        ]);

        IngestKbRevisionJob::dispatch($revision->id, $clean);

        $this->audit->record(
            action: 'kb.revision.queued',
            outcome: 'success',
            actor: $actor,
            subjectType: 'kb_document_revision',
            subjectId: (string) $revision->id,
        );

        return $revision;
    }

    public function processRevision(KbDocumentRevision $revision, string $rawText): KbDocumentRevision
    {
        if ($revision->status === 'active') {
            return $revision;
        }

        $expectedModel = (string) config('services.gemini.embedding_model', 'gemini-embedding-001');
        $expectedDims = (int) config('services.gemini.embedding_dimensions', 768);
        $chunks = $this->chunkText($rawText);

        $revision->forceFill(['status' => 'processing'])->save();

        try {
            $embeddedRows = [];
            foreach ($chunks as $index => $chunkText) {
                $vector = $this->gemini->embedText(
                    model: $expectedModel,
                    text: $chunkText,
                    taskType: 'RETRIEVAL_DOCUMENT',
                    dimensions: $expectedDims,
                );

                if (count($vector) !== $expectedDims) {
                    $revision->forceFill([
                        'status' => 'failed',
                        'error_code' => 'dimension_mismatch',
                    ])->save();

                    return $revision->refresh();
                }

                $embeddedRows[] = [
                    'index' => $index,
                    'content' => $chunkText,
                    'content_hash' => hash('sha256', $chunkText),
                    'token_count' => max(1, (int) ceil(mb_strlen($chunkText, 'UTF-8') / 4)),
                    'vector' => $vector,
                ];
            }

            DB::transaction(function () use ($revision, $embeddedRows): void {
                KbChunk::query()->where('revision_id', $revision->id)->delete();

                foreach ($embeddedRows as $row) {
                    $chunk = KbChunk::query()->create([
                        'document_id' => $revision->document_id,
                        'revision_id' => $revision->id,
                        'chunk_index' => $row['index'],
                        'content' => $row['content'],
                        'content_hash' => $row['content_hash'],
                        'token_count' => $row['token_count'],
                        'embedding_profile' => $revision->embedding_profile,
                    ]);

                    $toVector = match (DB::getDriverName()) {
                        'pgsql' => '?::vector',
                        'mariadb' => 'VEC_FromText(?)',
                        default => null,
                    };
                    if ($toVector !== null) {
                        $literal = '['.implode(',', array_map(static fn (float $v): string => sprintf('%.8F', $v), $row['vector'])).']';
                        DB::update("UPDATE kb_chunks SET embedding = {$toVector} WHERE id = ?", [$literal, $chunk->id]);
                    }
                }

                $revision->forceFill([
                    'status' => 'active',
                    'chunk_count' => count($embeddedRows),
                    'error_code' => null,
                ])->save();

                KbDocument::query()
                    ->whereKey($revision->document_id)
                    // A slow or retried older revision must not replace a newer one.
                    ->where(fn ($q) => $q->whereNull('active_revision_id')->orWhere('active_revision_id', '<', $revision->id))
                    ->update(['active_revision_id' => $revision->id]);
            });

            return $revision->refresh();
        } catch (\Throwable $e) {
            report($e);
            $revision->forceFill([
                'status' => 'failed',
                'error_code' => 'ingestion_failed',
            ])->save();

            return $revision->refresh();
        }
    }

    /**
     * @return list<string>
     */
    public function chunkText(string $text): array
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($words) || $words === []) {
            return [];
        }

        $chunkWords = max(1, (int) config('vibekit.ai.rag.chunk_words', self::CHUNK_WORDS));
        $overlapWords = max(0, (int) config('vibekit.ai.rag.overlap_words', self::OVERLAP_WORDS));
        $chunks = [];
        $step = max(1, $chunkWords - $overlapWords);
        $total = count($words);

        for ($offset = 0; $offset < $total; $offset += $step) {
            $slice = array_slice($words, $offset, $chunkWords);
            if ($slice !== []) {
                $chunks[] = implode(' ', $slice);
            }
            if ($offset + $chunkWords >= $total) {
                break;
            }
        }

        return $chunks;
    }
}
