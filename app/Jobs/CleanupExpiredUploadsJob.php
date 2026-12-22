<?php

namespace App\Jobs;

use App\Services\UploadService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CleanupExpiredUploadsJob implements ShouldQueue
{
    use Queueable;

    public function handle(UploadService $uploads): void
    {
        $uploads->cleanupExpired();
    }
}
