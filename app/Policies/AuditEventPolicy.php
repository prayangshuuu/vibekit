<?php

namespace App\Policies;

use App\Models\AuditEvent;
use App\Models\User;

class AuditEventPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isAdmin();
    }

    public function view(User $actor, AuditEvent $event): bool
    {
        return $actor->isAdmin();
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, AuditEvent $event): bool
    {
        return false;
    }

    public function delete(User $actor, AuditEvent $event): bool
    {
        return false;
    }
}
