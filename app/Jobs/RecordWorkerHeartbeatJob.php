<?php

namespace App\Jobs;

use App\Services\OperationsMonitor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Proves that a worker is really taking jobs, which a running process alone does not. */
class RecordWorkerHeartbeatJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(OperationsMonitor $monitor): void
    {
        $monitor->recordHeartbeat();
    }
}
