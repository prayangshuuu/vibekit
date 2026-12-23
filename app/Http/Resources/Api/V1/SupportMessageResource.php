<?php

namespace App\Http\Resources\Api\V1;

use App\Models\SupportMessage;
use App\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SupportMessage */
class SupportMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'sender_id' => (string) $this->sender_id,
            'body' => $this->body,
            'is_internal' => $this->is_internal,
            'upload_ids' => $this->uploads->map(fn (Upload $upload): string => (string) $upload->id)->values()->all(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
