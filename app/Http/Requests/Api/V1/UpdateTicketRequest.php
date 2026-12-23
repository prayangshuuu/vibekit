<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTicketRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', 'in:open,in_progress,waiting_on_user,resolved,closed'],
            'priority' => ['sometimes', 'string', 'in:low,normal,high,urgent'],
            'assigned_admin_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
