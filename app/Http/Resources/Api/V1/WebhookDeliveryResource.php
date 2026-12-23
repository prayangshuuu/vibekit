<?php

namespace App\Http\Resources\Api\V1;

use App\Models\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WebhookDelivery */
class WebhookDeliveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'delivery_uuid' => $this->delivery_uuid,
            'event' => $this->event,
            'status' => $this->status,
            'attempt_count' => $this->attempt_count,
            'last_attempt_at' => $this->last_attempt_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'attempts' => WebhookDeliveryAttemptResource::collection($this->whenLoaded('attempts')),
        ];
    }
}
