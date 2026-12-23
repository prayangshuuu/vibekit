<?php

namespace App\Jobs;

use App\Models\AiRun;
use App\Services\AiRunService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExecuteAiRunJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 15];

    public int $timeout = 90;

    public function __construct(public readonly int $runId)
    {
        $this->afterCommit();
    }

    public function handle(AiRunService $aiRuns): void
    {
        $run = AiRun::query()->find($this->runId);
        if ($run === null) {
            return;
        }

        // The sync driver cannot run a job again later, so there the first answer is final.
        $canRetry = $this->job !== null
            && $this->job->getConnectionName() !== 'sync'
            && $this->attempts() < $this->tries;

        if ($aiRuns->execute($run, $canRetry)->status === 'queued') {
            $this->release($this->backoff[$this->attempts() - 1] ?? 15);
        }
    }

    public function failed(\Throwable $e): void
    {
        app(AiRunService::class)->abandon($this->runId, 'provider_error');
    }
}
