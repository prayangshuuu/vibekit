<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class AdminUserActionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', 'in:suspend,unsuspend,require_reset,revoke_sessions,change_role'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'role' => ['sometimes', 'string', 'in:user,admin'],
            'suspended_until' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
