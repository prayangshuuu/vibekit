<?php

use App\Jobs\CleanupExpiredUploadsJob;
use App\Jobs\PurgeDeletedAccountJob;
use App\Jobs\RecordWorkerHeartbeatJob;
use App\Models\AccountDeletion;
use App\Services\AiRunService;
use App\Services\WebhookService;
use App\Support\PublicDemo;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn (AiRunService $aiRuns): int => $aiRuns->failStale())
    ->name('ai:fail-stale-runs')->everyMinute()->onOneServer()->withoutOverlapping(10);

Schedule::call(fn (WebhookService $webhooks): int => $webhooks->recoverStale())
    ->name('webhooks:recover-stale')->everyMinute()->onOneServer()->withoutOverlapping(10);

Schedule::job(new RecordWorkerHeartbeatJob)->everyMinute()->onOneServer();
Schedule::command('ops:check')->everyFiveMinutes()->onOneServer()->withoutOverlapping(10);

Schedule::job(new CleanupExpiredUploadsJob)->hourly()->onOneServer();

Schedule::call(function (): void {
    AccountDeletion::query()
        ->where('status', 'grace')
        ->where('purge_after', '<=', now())
        ->orderBy('id')
        ->chunkById(100, function ($deletions): void {
            foreach ($deletions as $deletion) {
                PurgeDeletedAccountJob::dispatch($deletion->id);
            }
        });
})->name('privacy:sweep-due-deletions')->hourly()->onOneServer()->withoutOverlapping();

Schedule::command('demo:reset')->daily()->when(fn (): bool => PublicDemo::isEnabled())->onOneServer()->withoutOverlapping(10);
