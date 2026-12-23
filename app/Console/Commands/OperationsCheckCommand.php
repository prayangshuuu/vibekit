<?php

namespace App\Console\Commands;

use App\Services\OperationsMonitor;
use Illuminate\Console\Command;

class OperationsCheckCommand extends Command
{
    protected $signature = 'ops:check';

    protected $description = 'Alert on a silent worker, queue backlog, failed jobs, AI provider errors and failed sign-ins';

    public function handle(OperationsMonitor $monitor): int
    {
        $problems = $monitor->problems();
        $monitor->alert($problems);

        foreach ($problems as $problem) {
            $this->error($problem);
        }

        if ($problems === []) {
            $this->info('No problems found.');
        }

        // Alerts are the output that matters. A non-zero exit would also make the scheduler report a crash.
        return self::SUCCESS;
    }
}
