<?php

namespace App\Http\Requests\Api\V1;

use App\Services\WebhookService;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateWebhookRequest extends FormRequest
{
    /** Checked before the rules, so someone else's record looks missing whatever was sent. */
    public function authorize(): Response
    {
        return Gate::inspect('manage', $this->route('endpoint'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'url' => ['sometimes', 'string', 'max:2048'],
            'subscribed_events' => ['sometimes', 'array', 'min:1'],
            'subscribed_events.*' => ['required', 'string', Rule::in(WebhookService::eventCatalog())],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }
}
