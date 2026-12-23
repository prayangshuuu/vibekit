<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAiRunRequest;
use App\Http\Resources\Api\V1\AiRunResource;
use App\Models\AiRun;
use App\Models\User;
use App\Services\AiRunService;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        $perPage = Pagination::perPage($request);
        $paginator = $query->paginate($perPage);

        /** @var list<AiRun> $items */
        $items = $paginator->items();

        return response()->json([
            'data' => AiRunResource::collection($items),
            'meta' => Pagination::meta($paginator),
        ]);
    }

    public function store(StoreAiRunRequest $request, AiRunService $aiRuns): JsonResponse
    {
        $validated = $request->validated();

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
            ->json(['data' => AiRunResource::make($run)], 202)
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
            'data' => AiRunResource::make($run),
        ]);
    }
}
