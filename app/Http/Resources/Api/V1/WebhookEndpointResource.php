<?php

namespace App\Http\Resources\Api\V1;

use App\Models\WebhookEndpoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WebhookEndpoint */
class WebhookEndpointResource extends JsonResource
{
    /** The secret is only known, and only ever shown, right after the endpoint is created. */
    public function __construct(WebhookEndpoint $resource, private readonly ?string $signingSecret = null)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'url' => $this->url,
            'subscribed_events' => $this->subscribed_events,
            'enabled' => $this->enabled,
            'created_at' => $this->created_at?->toIso8601String(),
            'signing_secret' => $this->when($this->signingSecret !== null, $this->signingSecret),
        ];
    }
}
