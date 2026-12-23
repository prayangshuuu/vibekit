<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ReviewReferralRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', 'in:approve,reject,reward'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'amount_cents' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ];
    }
}
