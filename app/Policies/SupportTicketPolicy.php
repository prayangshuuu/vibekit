<?php

namespace App\Policies;

use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class SupportTicketPolicy
{
    public function view(User $actor, SupportTicket $ticket): Response
    {
        return $ticket->user_id === $actor->id || $actor->isAdmin()
            ? Response::allow()
            : Response::denyAsNotFound('The requested resource was not found.');
    }
}
