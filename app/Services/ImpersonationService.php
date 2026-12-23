<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\ImpersonationSession;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ImpersonationService
{
    public const SESSION_KEY = 'impersonation_session_id';

    public function __construct(private readonly AuditService $audit) {}

    public function start(Request $request, User $admin, User $target, string $reason, ?int $ttlMinutes = null): ImpersonationSession
    {
        $resolvedTtl = max(1, $ttlMinutes ?? (int) config('vibekit.auth.impersonation_ttl_minutes', 15));
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => ['A reason is required to start impersonation.']]);
        }

        if (! $admin->isAdmin()) {
            throw new ApiException(403, 'forbidden', 'Only active admins can impersonate users.');
        }

        if ($admin->id === $target->id || $target->role === UserRole::Admin->value) {
            throw new ApiException(403, 'impersonation_forbidden', 'Cannot impersonate yourself or another admin.');
        }

        if (! $target->isActive()) {
            throw new ApiException(409, 'target_unavailable', 'Target user is not active.');
        }

        $session = ImpersonationSession::query()->create([
            'admin_id' => $admin->id,
            'target_user_id' => $target->id,
            'reason' => $cleanReason,
            'started_at' => now(),
            'expires_at' => now()->addMinutes($resolvedTtl),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);

        $request->session()->put(self::SESSION_KEY, $session->id);

        $this->audit->record(
            action: 'impersonation.started',
            outcome: 'success',
            actor: $admin,
            subjectType: 'user',
            subjectId: (string) $target->id,
            reason: $cleanReason,
            metadata: [
                'impersonation_session_id' => $session->id,
                'expires_at' => $session->expires_at->toIso8601String(),
            ],
        );

        return $session;
    }

    public function activeForRequest(Request $request): ?ImpersonationSession
    {
        if (! $request->hasSession()) {
            return null;
        }

        $sessionId = $request->session()->get(self::SESSION_KEY);
        if (! is_int($sessionId) && ! is_numeric($sessionId)) {
            return null;
        }

        $session = ImpersonationSession::query()
            ->with(['admin', 'targetUser'])
            ->find((int) $sessionId);

        if (
            $session === null
            || ! $session->isActive()
            || ! $session->admin instanceof User
            || ! $session->admin->isAdmin()
            || ! $session->targetUser instanceof User
            || ! $session->targetUser->isActive()
        ) {
            if ($session !== null && $session->ended_at === null) {
                $session->forceFill([
                    'ended_at' => now(),
                    'ended_reason' => $session->isActive() ? 'invalid_actor' : 'expired',
                ])->save();
            }
            $request->session()->forget(self::SESSION_KEY);

            return null;
        }

        return $session;
    }

    public function end(Request $request, string $endedReason = 'manual'): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $sessionId = $request->session()->pull(self::SESSION_KEY);
        if (! is_int($sessionId) && ! is_numeric($sessionId)) {
            return;
        }

        $session = ImpersonationSession::query()->with('admin')->find((int) $sessionId);
        if ($session !== null && $session->ended_at === null) {
            $session->forceFill([
                'ended_at' => now(),
                'ended_reason' => $endedReason,
            ])->save();

            $this->audit->record(
                action: 'impersonation.ended',
                outcome: 'success',
                actor: $session->admin,
                subjectType: 'user',
                subjectId: (string) $session->target_user_id,
                reason: $endedReason,
                metadata: [
                    'impersonation_session_id' => $session->id,
                ],
            );
        }
    }
}
