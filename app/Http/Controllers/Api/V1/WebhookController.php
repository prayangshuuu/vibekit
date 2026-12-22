<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookDeliveryAttempt;
use App\Models\WebhookEndpoint;
use App\Services\WebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class WebhookController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $endpoints = WebhookEndpoint::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $endpoints->map(fn (WebhookEndpoint $ep): array => $this->serializeEndpoint($ep))->all(),
        ]);
    }

    public function store(Request $request, WebhookService $webhooks): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'subscribed_events' => ['required', 'array', 'min:1'],
            'subscribed_events.*' => ['required', 'string', Rule::in(WebhookService::EVENT_CATALOG)],
            'enabled' => ['sometimes', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var list<string> $events */
        $events = array_map('strval', $validated['subscribed_events']);

        $created = $webhooks->createEndpoint(
            owner: $user,
            url: (string) $validated['url'],
            events: $events,
            enabled: (bool) ($validated['enabled'] ?? true),
        );

        return response()->json([
            'data' => [
                ...$this->serializeEndpoint($created['endpoint']),
                'signing_secret' => $created['signing_secret'],
            ],
        ], 201);
    }

    public function update(Request $request, WebhookEndpoint $endpoint, WebhookService $webhooks): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeEndpoint($user, $endpoint);

        $validated = $request->validate([
            'url' => ['sometimes', 'string', 'max:2048'],
            'subscribed_events' => ['sometimes', 'array', 'min:1'],
            'subscribed_events.*' => ['required', 'string', Rule::in(WebhookService::EVENT_CATALOG)],
            'enabled' => ['sometimes', 'boolean'],
        ]);

        $updates = [];
        if (isset($validated['url'])) {
            $updates['url'] = $webhooks->validateDestinationUrl((string) $validated['url']);
        }
        if (isset($validated['subscribed_events'])) {
            $updates['subscribed_events'] = array_values(array_unique(array_map('strval', $validated['subscribed_events'])));
        }
        if (array_key_exists('enabled', $validated)) {
            $updates['enabled'] = (bool) $validated['enabled'];
        }

        if ($updates !== []) {
            $endpoint->forceFill($updates)->save();
        }

        return response()->json([
            'data' => $this->serializeEndpoint($endpoint->refresh()),
        ]);
    }

    public function destroy(Request $request, WebhookEndpoint $endpoint, WebhookService $webhooks): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeEndpoint($user, $endpoint);

        $webhooks->deleteEndpoint($user, $endpoint);

        return response()->noContent();
    }

    public function rotateSecret(Request $request, WebhookEndpoint $endpoint, WebhookService $webhooks): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeEndpoint($user, $endpoint);

        $newSecret = $webhooks->rotateSecret($user, $endpoint);

        return response()->json([
            'data' => [
                'id' => (string) $endpoint->id,
                'signing_secret' => $newSecret,
            ],
        ]);
    }

    public function deliveries(Request $request, WebhookEndpoint $endpoint): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeEndpoint($user, $endpoint);

        $query = WebhookDelivery::query()
            ->where('endpoint_id', $endpoint->id)
            ->orderByDesc('id');

        $status = trim((string) $request->query('status', ''));
        if ($status !== '') {
            $query->where('status', $status);
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->paginate($perPage);

        /** @var list<WebhookDelivery> $items */
        $items = $paginator->items();

        return response()->json([
            'data' => array_map(fn (WebhookDelivery $d): array => $this->serializeDelivery($d), $items),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function showDelivery(Request $request, WebhookEndpoint $endpoint, WebhookDelivery $delivery): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeEndpoint($user, $endpoint);

        if ($delivery->endpoint_id !== $endpoint->id) {
            abort(404);
        }

        $attempts = $delivery->attempts()->orderBy('number')->limit(10)->get();

        return response()->json([
            'data' => [
                ...$this->serializeDelivery($delivery),
                'attempts' => $attempts->map(fn (WebhookDeliveryAttempt $a): array => [
                    'number' => $a->number,
                    'status' => $a->status,
                    'http_status' => $a->http_status,
                    'duration_ms' => $a->duration_ms,
                    'attempted_at' => Carbon::parse($a->attempted_at)->toIso8601String(),
                ])->all(),
            ],
        ]);
    }

    public function retryDelivery(Request $request, WebhookEndpoint $endpoint, WebhookDelivery $delivery, WebhookService $webhooks): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeEndpoint($user, $endpoint);

        if ($delivery->endpoint_id !== $endpoint->id) {
            abort(404);
        }

        $updated = $webhooks->retry($user, $delivery);

        return response()->json([
            'data' => $this->serializeDelivery($updated),
        ], 202);
    }

    private function authorizeEndpoint(User $user, WebhookEndpoint $endpoint): void
    {
        if ($endpoint->user_id !== $user->id) {
            abort(404);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeEndpoint(WebhookEndpoint $ep): array
    {
        return [
            'id' => (string) $ep->id,
            'url' => $ep->url,
            'subscribed_events' => $ep->subscribed_events,
            'enabled' => $ep->enabled,
            'created_at' => $ep->created_at !== null
                ? Carbon::parse($ep->created_at)->toIso8601String()
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDelivery(WebhookDelivery $d): array
    {
        return [
            'id' => (string) $d->id,
            'delivery_uuid' => $d->delivery_uuid,
            'event' => $d->event,
            'status' => $d->status,
            'attempt_count' => $d->attempt_count,
            'last_attempt_at' => $d->last_attempt_at !== null
                ? Carbon::parse($d->last_attempt_at)->toIso8601String()
                : null,
            'created_at' => $d->created_at !== null
                ? Carbon::parse($d->created_at)->toIso8601String()
                : null,
        ];
    }
}
