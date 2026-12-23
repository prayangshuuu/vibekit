<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'avatar_upload_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    /**
     * Refuse fields such as "email", which would otherwise look saved.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_diff(array_keys($this->all()), ['name', 'avatar_upload_id']) as $field) {
                $validator->errors()->add((string) $field, 'This field cannot be changed here.');
            }
        }];
    }
}
