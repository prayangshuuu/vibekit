<?php

namespace App\Http\Requests\Api\V1;

use App\Actions\Fortify\PasswordValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => $this->passwordRules(),
            'revoke_other_sessions' => ['sometimes', 'boolean'],
        ];
    }
}
