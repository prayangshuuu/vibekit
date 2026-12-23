<?php

namespace App\Jobs;

use App\Models\AiRun;
use App\Services\AiRunService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExecuteAiRunJob implements ShouldQueue
{
    use Queueable;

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
}
