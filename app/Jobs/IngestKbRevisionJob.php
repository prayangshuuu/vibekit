<?php

namespace App\Jobs;

use App\Models\KbDocumentRevision;
use App\Services\KbIngestionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IngestKbRevisionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [15, 60, 300];

    public int $timeout = 180;

    public function __construct(
        public readonly int $revisionId,
        public readonly string $rawText,
    ) {
        $this->afterCommit();
    }

    public function handle(KbIngestionService $ingestion): void
    {
        $revision = KbDocumentRevision::query()->find($this->revisionId);
        if ($revision === null) {
            return;
        }

        $ingestion->processRevision($revision, $this->rawText);
    }
}
