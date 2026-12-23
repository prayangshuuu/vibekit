<?php

namespace App\Jobs;

use App\Models\AiRun;
use App\Services\AiRunService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExecuteAiRunJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 30];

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

        $aiRuns->execute($run);
    }

    public function failed(\Throwable $e): void
    {
        app(AiRunService::class)->abandon($this->runId, 'provider_error');
    }
}
