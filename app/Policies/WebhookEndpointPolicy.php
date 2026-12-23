<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebhookEndpoint;
use Illuminate\Auth\Access\Response;

class WebhookEndpointPolicy
{
    /** Owner only: not even an admin may see or change where someone's events go. */
    public function manage(User $actor, WebhookEndpoint $endpoint): Response
    {
        return $endpoint->user_id === $actor->id
            ? Response::allow()
            : Response::denyAsNotFound('The requested resource was not found.');
    }
}
