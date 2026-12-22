<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = UserNotification::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->paginate($perPage);

        /** @var list<UserNotification> $items */
        $items = $paginator->items();

        $unreadCount = UserNotification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'data' => array_map(static fn (UserNotification $n): array => [
                'id' => (string) $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'body' => $n->body,
                'action_url' => $n->action_url,
                'is_required' => $n->is_required,
                'read_at' => $n->read_at !== null ? Carbon::parse($n->read_at)->toIso8601String() : null,
                'created_at' => $n->created_at !== null ? Carbon::parse($n->created_at)->toIso8601String() : null,
            ], $items),
            'meta' => [
                'unread_count' => $unreadCount,
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function markRead(Request $request, UserNotification $notification, NotificationService $notifications): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $notifications->markRead($user, $notification);

        return response()->json([
            'data' => [
                'id' => (string) $updated->id,
                'read_at' => $updated->read_at !== null ? Carbon::parse($updated->read_at)->toIso8601String() : null,
            ],
        ]);
    }

    public function readAll(Request $request, NotificationService $notifications): Response
    {
        /** @var User $user */
        $user = $request->user();
        $notifications->markAllRead($user);

        return response()->noContent();
    }

    public function preferences(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $prefs = NotificationPreference::query()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $prefs->map(fn (NotificationPreference $p): array => [
                'type' => $p->type,
                'in_app_enabled' => $p->in_app_enabled,
                'email_enabled' => $p->email_enabled,
            ])->all(),
        ]);
    }

    public function updatePreferences(Request $request, NotificationService $notifications): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['sometimes', 'nullable', 'string', 'max:64'],
            'in_app_enabled' => ['required', 'boolean'],
            'email_enabled' => ['required', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $pref = $notifications->updatePreference(
            user: $user,
            type: isset($validated['type']) ? (string) $validated['type'] : null,
            inAppEnabled: (bool) $validated['in_app_enabled'],
            emailEnabled: (bool) $validated['email_enabled'],
        );

        return response()->json([
            'data' => [
                'type' => $pref->type,
                'in_app_enabled' => $pref->in_app_enabled,
                'email_enabled' => $pref->email_enabled,
            ],
        ]);
    }
}
