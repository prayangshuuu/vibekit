<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\Upload;
use App\Models\User;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class TicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = SupportTicket::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->paginate($perPage);

        /** @var list<SupportTicket> $items */
        $items = $paginator->items();

        return response()->json([
            'data' => array_map(fn (SupportTicket $t): array => $this->serializeTicket($t), $items),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(Request $request, TicketService $tickets): JsonResponse
    {
        $validated = $request->validate([
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'body' => ['required', 'string', 'min:1', 'max:10000'],
            'priority' => ['sometimes', 'string', 'in:low,normal,high,urgent'],
            'upload_ids' => ['sometimes', 'array', 'max:5'],
            'upload_ids.*' => ['integer'],
        ]);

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
            'data' => $this->serializeTicket($ticket),
        ], 201);
    }

    public function show(Request $request, SupportTicket $ticket): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeAccess($user, $ticket);

        $messagesQuery = $ticket->messages()->with('uploads')->orderBy('id');
        if (! $user->isAdmin()) {
            $messagesQuery->where('is_internal', false);
        }

        return response()->json([
            'data' => [
                ...$this->serializeTicket($ticket),
                'messages' => $messagesQuery->get()->map(fn (SupportMessage $m): array => $this->serializeMessage($m))->all(),
            ],
        ]);
    }

    public function messages(Request $request, SupportTicket $ticket): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeAccess($user, $ticket);

        $messagesQuery = $ticket->messages()->with('uploads')->orderBy('id');
        if (! $user->isAdmin()) {
            $messagesQuery->where('is_internal', false);
        }

        return response()->json([
            'data' => $messagesQuery->get()->map(fn (SupportMessage $m): array => $this->serializeMessage($m))->all(),
        ]);
    }

    public function storeMessage(Request $request, SupportTicket $ticket, TicketService $tickets): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeAccess($user, $ticket);

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:10000'],
            'is_internal' => ['sometimes', 'boolean'],
            'upload_ids' => ['sometimes', 'array', 'max:5'],
            'upload_ids.*' => ['integer'],
        ]);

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
            'data' => $this->serializeMessage($message),
        ], 201);
    }

    public function close(Request $request, SupportTicket $ticket, TicketService $tickets): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->authorizeAccess($user, $ticket);

        $closed = $tickets->close($user, $ticket);

        return response()->json([
            'data' => $this->serializeTicket($closed),
        ]);
    }

    private function authorizeAccess(User $user, SupportTicket $ticket): void
    {
        if ($ticket->user_id !== $user->id && ! $user->isAdmin()) {
            abort(404);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTicket(SupportTicket $ticket): array
    {
        return [
            'id' => (string) $ticket->id,
            'user_id' => (string) $ticket->user_id,
            'assigned_admin_id' => $ticket->assigned_admin_id !== null ? (string) $ticket->assigned_admin_id : null,
            'subject' => $ticket->subject,
            'status' => $ticket->status,
            'priority' => $ticket->priority,
            'last_reply_at' => $ticket->last_reply_at !== null
                ? Carbon::parse($ticket->last_reply_at)->toIso8601String()
                : null,
            'closed_at' => $ticket->closed_at !== null
                ? Carbon::parse($ticket->closed_at)->toIso8601String()
                : null,
            'created_at' => $ticket->created_at !== null
                ? Carbon::parse($ticket->created_at)->toIso8601String()
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMessage(SupportMessage $message): array
    {
        return [
            'id' => (string) $message->id,
            'sender_id' => (string) $message->sender_id,
            'body' => $message->body,
            'is_internal' => $message->is_internal,
            'upload_ids' => $message->uploads->map(fn (Upload $u): string => (string) $u->id)->values()->all(),
            'created_at' => $message->created_at !== null
                ? Carbon::parse($message->created_at)->toIso8601String()
                : null,
        ];
    }
}
