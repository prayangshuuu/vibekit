<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Upload;
use App\Services\UploadService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Upload */
class UploadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'purpose' => $this->purpose,
            'file_name' => $this->file_name,
            'detected_mime' => $this->detected_mime,
            'byte_size' => $this->byte_size,
            'status' => $this->status,
            'download_url' => $this->status === 'ready' ? app(UploadService::class)->signedDownloadUrl($this->resource) : null,
            'expires_at' => $this->expires_at?->toIso8601String(),
        ];
    }
}
