<?php

use App\Jobs\CleanupExpiredUploadsJob;
use App\Jobs\PurgeDeletedAccountJob;
use App\Models\AccountDeletion;
use App\Services\AiRunService;
use App\Services\WebhookService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn (AiRunService $aiRuns): int => $aiRuns->failStale())
    ->name('ai:fail-stale-runs')->everyMinute()->onOneServer()->withoutOverlapping(10);

Schedule::call(fn (WebhookService $webhooks): int => $webhooks->recoverStale())
    ->name('webhooks:recover-stale')->everyMinute()->onOneServer()->withoutOverlapping(10);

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
