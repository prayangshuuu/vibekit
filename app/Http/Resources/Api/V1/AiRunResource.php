<?php

namespace App\Http\Resources\Api\V1;

use App\Models\AiRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AiRun */
class AiRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'conversation_id' => $this->conversation_id,
            'status' => $this->status,
            'result' => $this->result,
            'error_code' => $this->error_code,
            'prompt_version' => $this->promptVersion?->version,
            'model' => $this->model,
            'input_tokens' => $this->input_tokens,
            'output_tokens' => $this->output_tokens,
            'cache_hit' => $this->cache_hit,
            'latency_ms' => $this->latency_ms,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
