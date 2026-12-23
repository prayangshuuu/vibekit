<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\User;
use App\Services\AdminUserActionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminUserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::query()->orderBy('id');

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $escaped = addcslashes($search, '\\%_');
            $operator = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($escaped, $operator): void {
                $q->where('email_normalized', 'like', '%'.mb_strtolower($escaped, 'UTF-8').'%')
                    ->orWhere('name', $operator, '%'.$escaped.'%');
            });
        }

        $role = trim((string) $request->query('role', ''));
        if ($role !== '') {
            $query->where('role', $role);
        }

        $status = trim((string) $request->query('status', ''));
        if ($status !== '') {
            $query->where('status', $status);
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => collect($paginator->items())->map(fn (User $u): array => [
                'id' => (string) $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'status' => $u->status,
                'email_verified_at' => $u->email_verified_at !== null
                    ? Carbon::parse($u->email_verified_at)->toIso8601String()
                    : null,
                'suspended_until' => $u->suspended_until !== null
                    ? Carbon::parse($u->suspended_until)->toIso8601String()
                    : null,
                'reset_required_at' => $u->reset_required_at !== null
                    ? Carbon::parse($u->reset_required_at)->toIso8601String()
                    : null,
            ])->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function action(Request $request, User $user, AdminUserActionService $actions): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:suspend,unsuspend,require_reset,revoke_sessions,change_role'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'role' => ['sometimes', 'string', 'in:user,admin'],
            'suspended_until' => ['sometimes', 'nullable', 'date'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $actions->execute(
            actor: $actor,
            target: $user,
            action: (string) $validated['action'],
            reason: (string) $validated['reason'],
            params: $validated,
        );

        return response()->json([
            'data' => [
                'id' => (string) $updated->id,
                'role' => $updated->role,
                'status' => $updated->status,
                'auth_revision' => $updated->auth_revision,
                'suspended_until' => $updated->suspended_until !== null
                    ? Carbon::parse($updated->suspended_until)->toIso8601String()
                    : null,
                'reset_required_at' => $updated->reset_required_at !== null
                    ? Carbon::parse($updated->reset_required_at)->toIso8601String()
                    : null,
            ],
        ]);
    }

    public function auditEvents(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $query = AuditEvent::query()->orderByDesc('id');

        $action = trim((string) $request->query('action', ''));
        if ($action !== '') {
            $query->where('action', $action);
        }

        $paginator = $query->paginate($perPage);
        /** @var list<AuditEvent> $items */
        $items = $paginator->items();

        return response()->json([
            'data' => array_map(static fn (AuditEvent $event): array => [
                'id' => (string) $event->id,
                'action' => $event->action,
                'outcome' => $event->outcome,
                'actor_id' => $event->actor_id !== null ? (string) $event->actor_id : null,
                'subject_type' => $event->subject_type,
                'subject_id' => $event->subject_id,
                'reason' => $event->reason,
                'metadata' => $event->metadata,
                'occurred_at' => Carbon::parse($event->occurred_at)->toIso8601String(),
            ], $items),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
