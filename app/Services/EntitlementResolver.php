<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\User;
use App\Models\UserPlan;

class EntitlementResolver
{
    /**
     * Keys that entitlements may never define or override.
     *
     * @var list<string>
     */
    private const FORBIDDEN_ROLE_KEYS = ['role', 'roles', 'is_admin', 'admin'];

    /**
     * Resolve effective entitlements for a user. Never confers or elevates roles.
     *
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        $userPlan = UserPlan::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->first();

        $plan = $userPlan?->plan;
        if (! $plan instanceof Plan || ! $plan->enabled) {
            $plan = Plan::query()
                ->where('code', Plan::DEFAULT_CODE)
                ->where('enabled', true)
                ->first();
        }

        $entitlements = $plan instanceof Plan ? $plan->entitlements : [];

        foreach (self::FORBIDDEN_ROLE_KEYS as $forbidden) {
            unset($entitlements[$forbidden]);
        }

        return $entitlements;
    }

    public function limit(User $user, string $key, int $default = 0): int
    {
        $entitlements = $this->forUser($user);
        $value = $entitlements[$key] ?? $default;

        return is_numeric($value) ? (int) $value : $default;
    }

    public function allows(User $user, string $key): bool
    {
        $entitlements = $this->forUser($user);
        $value = $entitlements[$key] ?? false;

        return (bool) $value;
    }
}
