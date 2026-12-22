<?php

namespace App\Policies;

use App\Models\Plan;
use App\Models\User;

class PlanPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isActive();
    }

    public function view(User $actor, Plan $plan): bool
    {
        return $actor->isActive();
    }

    public function assign(User $actor): bool
    {
        return $actor->isAdmin();
    }
}
