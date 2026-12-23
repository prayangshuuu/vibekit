<?php

namespace App\Http\Resources\Api\V1;

use App\Models\NotificationPreference;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NotificationPreference */
class NotificationPreferenceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'type' => $this->type,
            'in_app_enabled' => $this->in_app_enabled,
            'email_enabled' => $this->email_enabled,
        ];
    }
}
