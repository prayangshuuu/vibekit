<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Services\WebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverWebhookJob implements ShouldQueue
{
    use Queueable;

    /**
     * Retries are managed explicitly by WebhookService::finalizeAttempt().
     */
    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public readonly int $deliveryId)
    {
        $this->afterCommit();
    }

    public function handle(WebhookService $webhooks): void
    {
        $delivery = WebhookDelivery::query()->find($this->deliveryId);
        if ($delivery === null) {
            return;
        }

        $webhooks->deliver($delivery);
    }
}
