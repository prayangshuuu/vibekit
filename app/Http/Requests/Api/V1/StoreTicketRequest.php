<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreTicketRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'body' => ['required', 'string', 'min:1', 'max:10000'],
            'priority' => ['sometimes', 'string', 'in:low,normal,high,urgent'],
            'upload_ids' => ['sometimes', 'array', 'max:5'],
            'upload_ids.*' => ['integer'],
        ];
    }
}
