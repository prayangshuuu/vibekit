<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminUserActionService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Execute a serialized, audited admin action against a target user.
     *
     * @param  array<string, mixed>  $params
     */
    public function execute(User $actor, User $target, string $action, string $reason, array $params = []): User
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => ['A reason is required for this admin action.']]);
        }

        if ($actor->id === $target->id && in_array($action, ['suspend', 'change_role'], true)) {
            throw new ApiException(409, 'self_action_forbidden', 'You cannot suspend or change the role of your own account.');
        }

        return DB::transaction(function () use ($actor, $target, $action, $cleanReason, $params): User {
            /** @var User $locked */
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            match ($action) {
                'suspend' => $this->suspend($locked, $params),
                'unsuspend' => $this->unsuspend($locked),
                'require_reset' => $this->requireReset($locked),
                'revoke_sessions' => $locked->revokeAllSessionsAndTokens(),
                'change_role' => $this->changeRole($locked, (string) ($params['role'] ?? '')),
                default => throw ValidationException::withMessages(['action' => ["Unsupported admin user action '{$action}'."]]),
            };

            $this->audit->record(
                action: "admin.user.{$action}",
                outcome: 'success',
                actor: $actor,
                subjectType: 'user',
                subjectId: (string) $locked->id,
                reason: $cleanReason,
                metadata: [
                    'target_email' => $locked->email,
                    'status' => $locked->status,
                    'role' => $locked->role,
                ],
            );

            return $locked->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function suspend(User $locked, array $params): void
    {
        $this->guardLastActiveAdmin($locked);

        $until = isset($params['suspended_until']) && is_string($params['suspended_until']) && $params['suspended_until'] !== ''
            ? Carbon::parse($params['suspended_until'])
            : null;

        $locked->forceFill([
            'status' => 'suspended',
            'suspended_until' => $until,
        ])->save();

        $locked->revokeAllSessionsAndTokens();
    }

    private function unsuspend(User $locked): void
    {
        $locked->forceFill([
            'status' => 'active',
            'suspended_until' => null,
        ])->save();
    }

    private function requireReset(User $locked): void
    {
        $locked->forceFill([
            'reset_required_at' => now(),
        ])->save();

        $locked->revokeAllSessionsAndTokens();
    }

    private function changeRole(User $locked, string $newRole): void
    {
        if (! in_array($newRole, [UserRole::User->value, UserRole::Admin->value], true)) {
            throw ValidationException::withMessages(['role' => ['Role must be user or admin.']]);
        }

        if ($locked->role === UserRole::Admin->value && $newRole !== UserRole::Admin->value) {
            $this->guardLastActiveAdmin($locked);
        }

        $locked->forceFill(['role' => $newRole])->save();
        $locked->revokeAllSessionsAndTokens();
    }

    private function guardLastActiveAdmin(User $locked): void
    {
        if ($locked->role !== UserRole::Admin->value || ! $locked->isActive()) {
            return;
        }

        $otherAdmin = User::query()
            ->where('role', UserRole::Admin->value)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->where('id', '!=', $locked->id)
            ->lockForUpdate()
            ->first(['id']);

        if ($otherAdmin === null) {
            throw new ApiException(409, 'last_admin_protected', 'Cannot suspend or demote the last active admin.');
        }
    }
}
