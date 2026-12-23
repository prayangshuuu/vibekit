<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreTicketMessageRequest extends FormRequest
{
    /** Checked before the rules, so someone else's record looks missing whatever was sent. */
    public function authorize(): Response
    {
        return Gate::inspect('view', $this->route('ticket'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:1', 'max:10000'],
            'is_internal' => ['sometimes', 'boolean'],
            'upload_ids' => ['sometimes', 'array', 'max:5'],
            'upload_ids.*' => ['integer'],
        ];
    }
}
