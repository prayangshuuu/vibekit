<?php

namespace App\Jobs;

use App\Models\AccountDeletion;
use App\Services\PrivacyService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PurgeDeletedAccountJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 120, 600];

    public int $timeout = 120;

    public function __construct(public readonly int $deletionId)
    {
        $this->afterCommit();
    }

    public function handle(PrivacyService $privacy): void
    {
        $deletion = AccountDeletion::query()->find($this->deletionId);
        if ($deletion === null) {
            return;
        }

        $privacy->purge($deletion);
    }
}
