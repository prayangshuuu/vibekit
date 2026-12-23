<?php

namespace App\Jobs;

use App\Models\UserExport;
use App\Services\PrivacyService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateUserExportJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $exportId)
    {
        $this->afterCommit();
    }

    public function handle(PrivacyService $privacy): void
    {
        $export = UserExport::query()->find($this->exportId);
        if ($export === null) {
            return;
        }

        $privacy->generateExport($export);
    }
}
