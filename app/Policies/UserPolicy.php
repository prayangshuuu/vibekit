<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isAdmin();
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->isAdmin() || $actor->id === $target->id;
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->isAdmin() || $actor->id === $target->id;
    }

    public function delete(User $actor, User $target): bool
    {
        if (! $actor->isAdmin() || $actor->id === $target->id) {
            return false;
        }

        if ($target->role === UserRole::Admin->value && $this->isLastActiveAdmin($target)) {
            return false;
        }

        return true;
    }

    public function manageRole(User $actor, User $target): bool
    {
        if (! $actor->isAdmin()) {
            return false;
        }

        if ($target->role === UserRole::Admin->value && $this->isLastActiveAdmin($target)) {
            return false;
        }

        return true;
    }

    public function manageStatus(User $actor, User $target): bool
    {
        if (! $actor->isAdmin()) {
            return false;
        }

        if ($target->role === UserRole::Admin->value && $this->isLastActiveAdmin($target)) {
            return false;
        }

        return true;
    }

    private function isLastActiveAdmin(User $target): bool
    {
        $otherActiveAdmins = User::query()
            ->where('role', UserRole::Admin->value)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->where('id', '!=', $target->id)
            ->count();

        return $otherActiveAdmins === 0;
    }
}
