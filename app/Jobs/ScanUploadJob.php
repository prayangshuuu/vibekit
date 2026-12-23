<?php

namespace App\Jobs;

use App\Models\Upload;
use App\Services\UploadService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ScanUploadJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 120, 600, 1800];

    public int $timeout = 60;

    public function __construct(public readonly int $uploadId)
    {
        $this->afterCommit();
    }

    public function handle(UploadService $uploads): void
    {
        $upload = Upload::query()->find($this->uploadId);
        if ($upload === null || $upload->status !== 'pending') {
            return;
        }

        $uploads->scanPendingUpload($upload);
    }
}
