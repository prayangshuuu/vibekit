<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use App\Services\LegalService;
use App\Services\UploadService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** @mixin User */
class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified_at' => $this->email_verified_at !== null ? Carbon::parse($this->email_verified_at)->toIso8601String() : null,
            'avatar_url' => app(UploadService::class)->avatarUrl($this->resource),
            'role' => $this->role,
            'legal_current' => app(LegalService::class)->hasAcceptedCurrent($this->resource),
        ];
    }
}
