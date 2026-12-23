<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTicketMessageRequest;
use App\Http\Requests\Api\V1\StoreTicketRequest;
use App\Http\Resources\Api\V1\SupportMessageResource;
use App\Http\Resources\Api\V1\SupportTicketResource;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\TicketService;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $perPage = Pagination::perPage($request);
        $paginator = SupportTicket::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->paginate($perPage);

        /** @var list<SupportTicket> $items */
        $items = $paginator->items();

        return response()->json([
            'data' => SupportTicketResource::collection($items),
            'meta' => Pagination::meta($paginator),
        ]);
    }

    public function store(StoreTicketRequest $request, TicketService $tickets): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();
        /** @var list<int> $uploadIds */
        $uploadIds = array_map('intval', $validated['upload_ids'] ?? []);

        $ticket = $tickets->create(
            owner: $user,
            subject: (string) $validated['subject'],
            body: (string) $validated['body'],
            priority: (string) ($validated['priority'] ?? 'normal'),
            uploadIds: $uploadIds,
        );

        return response()->json([
            'data' => SupportTicketResource::make($ticket),
        ], 201);
    }

    public function show(Request $request, SupportTicket $ticket): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('view', $ticket);

        $messagesQuery = $ticket->messages()->with('uploads')->orderBy('id');
        if (! $user->isAdmin()) {
            $messagesQuery->where('is_internal', false);
        }

        // Only the messages this person may read, so internal notes stay out.
        $ticket->setRelation('messages', $messagesQuery->get());

        return response()->json([
            'data' => SupportTicketResource::make($ticket),
        ]);
    }

    public function messages(Request $request, SupportTicket $ticket): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('view', $ticket);

        $messagesQuery = $ticket->messages()->with('uploads')->orderBy('id');
        if (! $user->isAdmin()) {
            $messagesQuery->where('is_internal', false);
        }

        return response()->json([
            'data' => SupportMessageResource::collection($messagesQuery->get()),
        ]);
    }

    public function storeMessage(StoreTicketMessageRequest $request, SupportTicket $ticket, TicketService $tickets): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validated();

        /** @var list<int> $uploadIds */
        $uploadIds = array_map('intval', $validated['upload_ids'] ?? []);

        $message = $tickets->reply(
            actor: $user,
            ticket: $ticket,
            body: (string) $validated['body'],
            isInternal: (bool) ($validated['is_internal'] ?? false),
            uploadIds: $uploadIds,
        );
        $message->load('uploads');

        return response()->json([
            'data' => SupportMessageResource::make($message),
        ], 201);
    }

    public function close(Request $request, SupportTicket $ticket, TicketService $tickets): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('view', $ticket);

        $closed = $tickets->close($user, $ticket);

        return response()->json([
            'data' => SupportTicketResource::make($closed),
        ]);
    }
}
