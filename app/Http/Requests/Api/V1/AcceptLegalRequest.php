<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class AcceptLegalRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'terms_version' => ['sometimes', 'nullable', 'string', 'max:64'],
            'privacy_version' => ['sometimes', 'nullable', 'string', 'max:64'],
            'document_version_ids' => ['sometimes', 'array'],
            'document_version_ids.*' => ['integer'],
        ];
    }
}
