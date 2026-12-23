<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiRun;
use App\Models\User;
use App\Services\AiRunService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AiRunController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = AiRun::query()
            ->with('promptVersion')
            ->where('user_id', $user->id)
            ->orderByDesc('id');

        $conversationId = $request->query('conversation_id');
        if (is_string($conversationId) && trim($conversationId) !== '') {
            $query->where('conversation_id', trim($conversationId));
        }

        $status = $request->query('status');
        if (is_string($status) && trim($status) !== '') {
            $query->where('status', trim($status));
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->paginate($perPage);

        /** @var list<AiRun> $items */
        $items = $paginator->items();

        return response()->json([
            'data' => array_map(fn (AiRun $run): array => $this->serializeRun($run), $items),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(Request $request, AiRunService $aiRuns): JsonResponse
    {
        $validated = $request->validate([
            'prompt_key' => ['required', 'string', 'max:64'],
            'input' => ['required', 'string', 'max:8000'],
            'conversation_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $idempotencyKey = $request->header('Idempotency-Key');

        $run = $aiRuns->submit(
            user: $user,
            promptKey: (string) $validated['prompt_key'],
            inputText: (string) $validated['input'],
            conversationId: isset($validated['conversation_id']) ? (string) $validated['conversation_id'] : null,
            idempotencyKey: is_string($idempotencyKey) ? $idempotencyKey : null,
        );

        $run->load('promptVersion');

        return response()
            ->json(['data' => $this->serializeRun($run)], 202)
            ->header('Location', route('api.v1.ai.runs.show', ['run' => $run->id]));
    }

    public function show(Request $request, AiRun $run): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($run->user_id !== $user->id) {
            abort(404);
        }

        $run->load('promptVersion');

        return response()->json([
            'data' => $this->serializeRun($run),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRun(AiRun $run): array
    {
        return [
            'id' => (string) $run->id,
            'conversation_id' => $run->conversation_id,
            'status' => $run->status,
            'result' => $run->result,
            'error_code' => $run->error_code,
            'prompt_version' => $run->promptVersion?->version,
            'model' => $run->model,
            'input_tokens' => $run->input_tokens,
            'output_tokens' => $run->output_tokens,
            'cache_hit' => $run->cache_hit,
            'latency_ms' => $run->latency_ms,
            'created_at' => $run->created_at !== null
                ? Carbon::parse($run->created_at)->toIso8601String()
                : null,
        ];
    }
}
