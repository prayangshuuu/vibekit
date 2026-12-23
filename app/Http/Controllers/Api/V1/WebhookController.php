<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreWebhookRequest;
use App\Http\Requests\Api\V1\UpdateWebhookRequest;
use App\Http\Resources\Api\V1\WebhookDeliveryResource;
use App\Http\Resources\Api\V1\WebhookEndpointResource;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\WebhookService;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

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
            'data' => WebhookEndpointResource::collection($endpoints),
        ]);
    }

    public function store(StoreWebhookRequest $request, WebhookService $webhooks): JsonResponse
    {
        $validated = $request->validated();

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
            'data' => new WebhookEndpointResource($created['endpoint'], $created['signing_secret']),
        ], 201);
    }

    public function update(UpdateWebhookRequest $request, WebhookEndpoint $endpoint, WebhookService $webhooks): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validated();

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
            'data' => WebhookEndpointResource::make($endpoint->refresh()),
        ]);
    }

    public function destroy(Request $request, WebhookEndpoint $endpoint, WebhookService $webhooks): Response
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('manage', $endpoint);

        $webhooks->deleteEndpoint($user, $endpoint);

        return response()->noContent();
    }

    public function rotateSecret(Request $request, WebhookEndpoint $endpoint, WebhookService $webhooks): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('manage', $endpoint);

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
        Gate::authorize('manage', $endpoint);

        $query = WebhookDelivery::query()
            ->where('endpoint_id', $endpoint->id)
            ->orderByDesc('id');

        $status = trim((string) $request->query('status', ''));
        if ($status !== '') {
            $query->where('status', $status);
        }

        $perPage = Pagination::perPage($request);
        $paginator = $query->paginate($perPage);

        /** @var list<WebhookDelivery> $items */
        $items = $paginator->items();

        return response()->json([
            'data' => WebhookDeliveryResource::collection($items),
            'meta' => Pagination::meta($paginator),
        ]);
    }

    public function showDelivery(Request $request, WebhookEndpoint $endpoint, WebhookDelivery $delivery): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('manage', $endpoint);

        if ($delivery->endpoint_id !== $endpoint->id) {
            abort(404);
        }

        $delivery->setRelation('attempts', $delivery->attempts()->orderBy('number')->limit(10)->get());

        return response()->json([
            'data' => WebhookDeliveryResource::make($delivery),
        ]);
    }

    public function retryDelivery(Request $request, WebhookEndpoint $endpoint, WebhookDelivery $delivery, WebhookService $webhooks): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('manage', $endpoint);

        if ($delivery->endpoint_id !== $endpoint->id) {
            abort(404);
        }

        $updated = $webhooks->retry($user, $delivery);

        return response()->json([
            'data' => WebhookDeliveryResource::make($updated),
        ], 202);
    }
}
