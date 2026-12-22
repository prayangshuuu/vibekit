<?php

namespace App\Console\Commands;

use App\Services\RuntimeSettingsService;
use Illuminate\Console\Command;

class RecoverMaintenanceCommand extends Command
{
    protected $signature = 'vibekit:recover-maintenance {--reason=Operator maintenance recovery : Audit reason}';

    protected $description = 'Disable maintenance mode with an immutable audit entry';

    public function handle(RuntimeSettingsService $settings): int
    {
        $reason = (string) $this->option('reason');
        $revision = $settings->recoverMaintenance(reason: $reason);

        $this->info("Maintenance mode disabled (revision {$revision}).");

        return self::SUCCESS;
    }
}
