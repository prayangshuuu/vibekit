<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SignInEvent;
use App\Models\User;
use App\Services\AuditService;
use App\Support\Api\ApiException;
use App\Support\Api\CursorPaginator;
use App\Support\PublicDemo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SessionController extends Controller
{
    /**
     * List recent sign-in events for the authenticated user.
     */
    public function signIns(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $paginated = CursorPaginator::paginate(
            $request,
            SignInEvent::query()->where('user_id', $user->id),
            fn (SignInEvent $event): array => [
                'id' => (string) $event->id,
                'occurred_at' => Carbon::parse($event->occurred_at)->toIso8601String(),
                'device' => $event->device,
                'browser' => $event->browser,
                'ip' => PublicDemo::isShared($user) ? 'Hidden' : $event->ip_address,
                'method' => $event->method,
                'status' => $event->status,
            ],
            sortColumn: 'occurred_at',
            direction: 'desc',
        );

        return response()->json($paginated);
    }

    /**
     * List active database sessions for the authenticated user using opaque IDs.
     */
    public function sessions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;

        $rows = DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->get()
            ->map(function (object $row) use ($currentSessionId, $user): array {
                $opaqueId = is_string($row->opaque_id ?? null) && $row->opaque_id !== ''
                    ? $row->opaque_id
                    : (string) Str::ulid();

                if (! is_string($row->opaque_id ?? null) || $row->opaque_id === '') {
                    DB::table(config('session.table', 'sessions'))
                        ->where('id', $row->id)
                        ->update(['opaque_id' => $opaqueId]);
                }

                $ua = (string) ($row->user_agent ?? '');

                return [
                    'id' => $opaqueId,
                    'device' => str_contains(strtolower($ua), 'mobile') ? 'Mobile' : 'Desktop',
                    'browser' => str_contains($ua, 'Chrome/') ? 'Chrome' : (str_contains($ua, 'Firefox/') ? 'Firefox' : 'Browser'),
                    'ip' => PublicDemo::isShared($user) ? 'Hidden' : $row->ip_address,
                    'last_active_at' => Carbon::createFromTimestamp((int) $row->last_activity)->toIso8601String(),
                    'current' => $currentSessionId !== null && $row->id === $currentSessionId,
                ];
            })
            ->values();

        return response()->json(['data' => $rows]);
    }

    /**
     * Revoke another active session by opaque ID with immediate revision enforcement.
     */
    public function revokeSession(Request $request, string $sessionOpaqueId, AuditService $audit): Response
    {
        /** @var User $user */
        $user = $request->user();
        $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;

        $target = DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->where('opaque_id', $sessionOpaqueId)
            ->first();

        if ($target === null) {
            throw new ApiException(404, 'not_found', 'Session not found.');
        }

        if ($currentSessionId !== null && $target->id === $currentSessionId) {
            throw new ApiException(409, 'state_conflict', 'Current session must be terminated through logout.');
        }

        DB::table(config('session.table', 'sessions'))
            ->where('id', $target->id)
            ->delete();

        $user->increment('auth_revision');
        $user->refresh();

        if ($request->hasSession()) {
            $request->session()->put('auth_revision', $user->auth_revision);
        }
        if ($currentSessionId !== null) {
            DB::table(config('session.table', 'sessions'))
                ->where('id', $currentSessionId)
                ->update(['auth_revision' => $user->auth_revision]);
        }

        $audit->record(
            action: 'session.revoked',
            outcome: 'success',
            actor: $user,
            subjectType: 'session',
            subjectId: $sessionOpaqueId,
        );

        return response()->noContent();
    }
}
