<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Controllers\Api\V1\TokenController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTokenRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'abilities' => ['required', 'array', 'min:1', 'max:6'],
            'abilities.*' => ['required', 'string', Rule::in(TokenController::SUPPORTED_ABILITIES)],
            'expires_at' => ['required', 'date', 'after:now', 'before_or_equal:'.now()->addDays(365)->toIso8601String()],
        ];
    }
}
