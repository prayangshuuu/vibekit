<?php

namespace App\Http\Resources\Api\V1;

use App\Models\WebhookDeliveryAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** @mixin WebhookDeliveryAttempt */
class WebhookDeliveryAttemptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'number' => $this->number,
            'status' => $this->status,
            'http_status' => $this->http_status,
            'duration_ms' => $this->duration_ms,
            'attempted_at' => Carbon::parse($this->attempted_at)->toIso8601String(),
        ];
    }
}
