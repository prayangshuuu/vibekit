<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminTicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = SupportTicket::query()->orderByDesc('id');

        $status = trim((string) $request->query('status', ''));
        if ($status !== '') {
            $query->where('status', $status);
        }

        $priority = trim((string) $request->query('priority', ''));
        if ($priority !== '') {
            $query->where('priority', $priority);
        }

        $assigned = trim((string) $request->query('assigned_admin_id', ''));
        if ($assigned !== '' && ctype_digit($assigned)) {
            $query->where('assigned_admin_id', (int) $assigned);
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $escaped = addcslashes($search, '\\%_');
            $operator = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where('subject', $operator, '%'.$escaped.'%');
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->paginate($perPage);

        /** @var list<SupportTicket> $items */
        $items = $paginator->items();

        return response()->json([
            'data' => array_map(static fn (SupportTicket $t): array => [
                'id' => (string) $t->id,
                'user_id' => (string) $t->user_id,
                'assigned_admin_id' => $t->assigned_admin_id !== null ? (string) $t->assigned_admin_id : null,
                'subject' => $t->subject,
                'status' => $t->status,
                'priority' => $t->priority,
                'last_reply_at' => $t->last_reply_at !== null
                    ? Carbon::parse($t->last_reply_at)->toIso8601String()
                    : null,
            ], $items),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function update(Request $request, SupportTicket $ticket, TicketService $tickets): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', 'in:open,in_progress,waiting_on_user,resolved,closed'],
            'priority' => ['sometimes', 'string', 'in:low,normal,high,urgent'],
            'assigned_admin_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        /** @var User $admin */
        $admin = $request->user();

        $updated = $tickets->adminUpdate(
            admin: $admin,
            ticket: $ticket,
            status: isset($validated['status']) ? (string) $validated['status'] : null,
            priority: isset($validated['priority']) ? (string) $validated['priority'] : null,
            assignedAdminId: isset($validated['assigned_admin_id']) ? (int) $validated['assigned_admin_id'] : null,
            clearAssignee: array_key_exists('assigned_admin_id', $validated) && $validated['assigned_admin_id'] === null,
        );

        return response()->json([
            'data' => [
                'id' => (string) $updated->id,
                'status' => $updated->status,
                'priority' => $updated->priority,
                'assigned_admin_id' => $updated->assigned_admin_id !== null ? (string) $updated->assigned_admin_id : null,
                'closed_at' => $updated->closed_at !== null
                    ? Carbon::parse($updated->closed_at)->toIso8601String()
                    : null,
            ],
        ]);
    }
}
