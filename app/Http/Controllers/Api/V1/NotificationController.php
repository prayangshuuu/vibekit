<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Module;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateNotificationPreferenceRequest;
use App\Http\Resources\Api\V1\NotificationPreferenceResource;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\NotificationService;
use App\Support\Api\Pagination;
use Illuminate\Database\Eloquent\Builder;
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

        $perPage = Pagination::perPage($request);
        $paginator = $this->visible($user)
            ->orderByDesc('id')
            ->paginate($perPage);

        /** @var list<UserNotification> $items */
        $items = $paginator->items();

        $unreadCount = $this->visible($user)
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
                ...Pagination::meta($paginator),
            ],
        ]);
    }

    /**
     * Leaves out notifications of modules that are off, because they link to pages that are closed.
     *
     * @return Builder<UserNotification>
     */
    private function visible(User $user): Builder
    {
        $query = UserNotification::query()->where('user_id', $user->id);

        foreach (Module::hiddenNotificationPrefixes() as $prefix) {
            $query->where('type', 'not like', $prefix.'%');
        }

        return $query;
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
            'data' => NotificationPreferenceResource::collection($prefs),
        ]);
    }

    public function updatePreferences(UpdateNotificationPreferenceRequest $request, NotificationService $notifications): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();

        $pref = $notifications->updatePreference(
            user: $user,
            type: isset($validated['type']) ? (string) $validated['type'] : null,
            inAppEnabled: (bool) $validated['in_app_enabled'],
            emailEnabled: (bool) $validated['email_enabled'],
        );

        return response()->json([
            'data' => NotificationPreferenceResource::make($pref),
        ]);
    }
}
