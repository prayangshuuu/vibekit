<?php

namespace App\Http\Requests\Api\V1;

use App\Services\AiRunService;
use Illuminate\Foundation\Http\FormRequest;

class StoreAiRunRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'prompt_key' => ['required', 'string', 'max:64'],
            'input' => ['required', 'string', 'max:'.config('vibekit.ai.max_input_chars', AiRunService::MAX_INPUT_CHARS)],
            'conversation_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
