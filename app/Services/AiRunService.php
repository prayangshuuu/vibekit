<?php

namespace App\Services;

use App\Contracts\GeminiClientInterface;
use App\Jobs\ExecuteAiRunJob;
use App\Models\AiConversationMessage;
use App\Models\AiPromptVersion;
use App\Models\AiResponseCache;
use App\Models\AiRun;
use App\Models\AiTokenBudget;
use App\Models\KbDocument;
use App\Models\User;
use App\Support\Ai\TransientProviderException;
use App\Support\Api\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AiRunService
{
    public const DAILY_USER_CAP = 50_000;

    public const DAILY_GLOBAL_CAP = 1_000_000;

    public const MAX_INPUT_CHARS = 8_000;

    public const MAX_OUTPUT_TOKENS = 1_024;

    public const MAX_HISTORY_EXCHANGES = 6;

    /** Ceiling for instructions, input, history and retrieved context together. */
    public const MAX_PROMPT_TOKENS = 8_192;

    /** One request, plus the single corrective retry. */
    private const MAX_PROVIDER_CALLS = 2;

    private const CORRECTION = "\nYour previous response was invalid JSON or failed schema validation. Return ONLY valid JSON matching the schema.";

    public function __construct(
        private readonly RuntimeSettingsService $settings,
        private readonly AiPromptService $prompts,
        private readonly GeminiClientInterface $gemini,
        private readonly KbRetrievalService $retrieval,
        private readonly AuditService $audit,
    ) {}

    public function submit(
        User $user,
        string $promptKey,
        string $inputText,
        ?string $conversationId = null,
        ?string $idempotencyKey = null,
    ): AiRun {
        if (! $this->settings->flag('flag_ai_enabled')) {
            throw new ApiException(403, 'feature_disabled', 'AI features are currently disabled.');
        }

        $normalizedInput = $this->normalizeAndValidateInput($inputText);

        $idempotencyKey = trim((string) $idempotencyKey);
        if ($idempotencyKey === '') {
            return $this->createRun($user, $promptKey, $normalizedInput, $conversationId, null);
        }

        $existing = $this->findByIdempotencyKey($user, $idempotencyKey);
        if ($existing !== null) {
            return $existing;
        }

        try {
            return $this->createRun($user, $promptKey, $normalizedInput, $conversationId, $idempotencyKey);
        } catch (UniqueConstraintViolationException $e) {
            // An identical request got there first. Its run is the answer to this one too.
            return $this->findByIdempotencyKey($user, $idempotencyKey) ?? throw $e;
        }
    }

    private function findByIdempotencyKey(User $user, string $idempotencyKey): ?AiRun
    {
        return AiRun::query()
            ->where('user_id', $user->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    private function createRun(
        User $user,
        string $promptKey,
        string $normalizedInput,
        ?string $conversationId,
        ?string $idempotencyKey,
    ): AiRun {
        $version = $this->prompts->latestPublished($promptKey);
        if (! $version instanceof AiPromptVersion) {
            throw ValidationException::withMessages(['prompt_key' => ['Prompt key is not published or enabled.']]);
        }

        $history = $this->loadHistory($user, $promptKey, $conversationId);
        $corpusEpoch = $this->corpusEpoch($user);
        $cacheKey = $this->computeCacheKey($user, $version, $normalizedInput, $history, $corpusEpoch);

        $cached = AiResponseCache::query()
            ->where('cache_key', $cacheKey)
            ->where('user_id', $user->id)
            ->where('expires_at', '>', now())
            ->first();

        if ($cached !== null) {
            return AiRun::query()->create([
                'user_id' => $user->id,
                'prompt_id' => $version->prompt_id,
                'prompt_version_id' => $version->id,
                'conversation_id' => $conversationId,
                'idempotency_key' => $idempotencyKey,
                'input_text' => $normalizedInput,
                'status' => 'succeeded',
                'result' => $cached->result,
                'model' => $version->model,
                'input_tokens' => 0,
                'output_tokens' => 0,
                'reserved_tokens' => 0,
                'cache_hit' => true,
                'latency_ms' => 0,
            ]);
        }

        $estimatedTokens = $this->estimateRunTokens($user, $version, $normalizedInput, $history);

        $run = DB::transaction(function () use ($user, $version, $normalizedInput, $conversationId, $idempotencyKey, $estimatedTokens): AiRun {
            $this->reserveBudget($user, $estimatedTokens);

            $run = AiRun::query()->create([
                'user_id' => $user->id,
                'prompt_id' => $version->prompt_id,
                'prompt_version_id' => $version->id,
                'conversation_id' => $conversationId,
                'idempotency_key' => $idempotencyKey,
                'input_text' => $normalizedInput,
                'status' => 'queued',
                'result' => null,
                'model' => $version->model,
                'reserved_tokens' => $estimatedTokens,
                'deadline_at' => now()->addSeconds(60),
            ]);

            ExecuteAiRunJob::dispatch($run->id);

            return $run;
        });

        $this->audit->record(
            action: 'ai.run.submitted',
            outcome: 'success',
            actor: $user,
            subjectType: 'ai_run',
            subjectId: (string) $run->id,
            metadata: ['prompt_key' => $promptKey, 'model' => $version->model],
        );

        return $run;
    }

    /**
     * With $canRetry, a run that hits a temporary provider problem goes back to "queued" and keeps its token reservation.
     */
    public function execute(AiRun $run, bool $canRetry = false): AiRun
    {
        $claimed = AiRun::query()
            ->whereKey($run->id)
            ->where('status', 'queued')
            ->update(['status' => 'running']);

        if ($claimed === 0) {
            return $run->refresh();
        }

        $run = $run->refresh();
        $budgetDate = $run->created_at?->toDateString();
        $user = $run->user;
        $version = $run->promptVersion;
        if (
            $user === null
            || ! $user->isActive()
            || ! $this->settings->flag('flag_ai_enabled')
            || $version === null
            || $version->prompt === null
            || ! $version->prompt->enabled
        ) {
            if ($user !== null) {
                $this->reconcileBudget($user, $run->reserved_tokens, 0, $budgetDate);
            }

            $run->forceFill([
                'status' => 'failed',
                'error_code' => 'unavailable',
                'result' => null,
            ])->save();

            return $run->refresh();
        }

        if ($run->deadline_at !== null && $run->deadline_at->isPast()) {
            $this->reconcileBudget($user, $run->reserved_tokens, 0, $budgetDate);

            $run->forceFill([
                'status' => 'failed',
                'error_code' => 'deadline_exceeded',
                'result' => null,
            ])->save();

            return $run->refresh();
        }

        $start = hrtime(true);
        $totalInputTokens = 0;
        $totalOutputTokens = 0;

        try {
            $promptKey = $version->prompt->key;
            $history = $this->loadHistory($user, $promptKey, $run->conversation_id);

            $contextSnippets = [];
            if ($this->hasEligibleDocuments($user)) {
                $contextSnippets = $this->retrieval->retrieve($user, $run->input_text);
            }

            $delimitedInput = $this->buildBoundedPromptInput($version->system_prompt, $run->input_text, $history, $contextSnippets);

            $maxOutputTokens = $this->maxOutputTokens();
            $response = $this->gemini->generateStructured(
                model: $version->model,
                systemPrompt: $version->system_prompt,
                userInput: $delimitedInput,
                responseSchema: $version->response_schema,
                maxOutputTokens: $maxOutputTokens,
            );

            $totalInputTokens += $response['input_tokens'];
            $totalOutputTokens += $response['output_tokens'];

            $decoded = $this->decodeAndValidate($response['raw_text'], $version->response_schema);

            if ($decoded === null) {
                $retryResponse = $this->gemini->generateStructured(
                    model: $version->model,
                    systemPrompt: $version->system_prompt.self::CORRECTION,
                    userInput: $delimitedInput,
                    responseSchema: $version->response_schema,
                    maxOutputTokens: $maxOutputTokens,
                );
                $totalInputTokens += $retryResponse['input_tokens'];
                $totalOutputTokens += $retryResponse['output_tokens'];
                $decoded = $this->decodeAndValidate($retryResponse['raw_text'], $version->response_schema);
            }

            $latencyMs = (int) round((hrtime(true) - $start) / 1_000_000);

            $usage = [
                'input_tokens' => $totalInputTokens,
                'output_tokens' => $totalOutputTokens,
                'latency_ms' => $latencyMs,
            ];

            if ($decoded === null) {
                $this->finish($run, $user, ['status' => 'failed', 'error_code' => 'invalid_model_output', 'result' => null, ...$usage]);

                return $run->refresh();
            }

            if (! $this->finish($run, $user, ['status' => 'succeeded', 'error_code' => null, 'result' => $decoded, ...$usage])) {
                return $run->refresh();
            }
        } catch (\Throwable $e) {
            // Tokens already spent must be settled now, so only an attempt that used none is repeated.
            if ($canRetry && $e instanceof TransientProviderException && $totalInputTokens + $totalOutputTokens === 0) {
                AiRun::query()->whereKey($run->id)->where('status', 'running')->update(['status' => 'queued']);

                return $run->refresh();
            }

            report($e);

            $this->finish($run, $user, [
                'status' => 'failed',
                'error_code' => 'provider_error',
                'result' => null,
                'input_tokens' => $totalInputTokens,
                'output_tokens' => $totalOutputTokens,
                'latency_ms' => (int) round((hrtime(true) - $start) / 1_000_000),
            ]);

            return $run->refresh();
        }

        // The result is saved. A failure from here on costs a cache entry or history, never the run.
        try {
            // Store private cache (10-minute TTL)
            $corpusEpoch = $this->corpusEpoch($user);
            $cacheKey = $this->computeCacheKey($user, $version, $run->input_text, $history, $corpusEpoch);
            AiResponseCache::query()->updateOrCreate(
                ['cache_key' => $cacheKey],
                [
                    'user_id' => $user->id,
                    'prompt_version_id' => $version->id,
                    'corpus_epoch' => $corpusEpoch,
                    'result' => $decoded,
                    'expires_at' => now()->addMinutes(10),
                ],
            );

            // Persist encrypted bounded conversation history
            if ($run->conversation_id !== null && $run->conversation_id !== '') {
                AiConversationMessage::query()->create([
                    'user_id' => $user->id,
                    'prompt_key' => $promptKey,
                    'conversation_id' => $run->conversation_id,
                    'role' => 'user',
                    'content_ciphertext' => Crypt::encryptString($run->input_text),
                ]);
                AiConversationMessage::query()->create([
                    'user_id' => $user->id,
                    'prompt_key' => $promptKey,
                    'conversation_id' => $run->conversation_id,
                    'role' => 'assistant',
                    'content_ciphertext' => Crypt::encryptString((string) json_encode($decoded)),
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $run->refresh();
    }

    /**
     * Save the outcome and settle its tokens together, once. Returns false if the run was already finished.
     *
     * @param  array{status: string, error_code: string|null, result: array<string, mixed>|null, input_tokens: int, output_tokens: int, latency_ms: int}  $outcome
     */
    private function finish(AiRun $run, User $user, array $outcome): bool
    {
        return DB::transaction(function () use ($run, $user, $outcome): bool {
            $current = AiRun::query()->whereKey($run->id)->lockForUpdate()->first();
            if ($current === null || $current->status !== 'running') {
                return false;
            }

            $this->reconcileBudget(
                $user,
                $current->reserved_tokens,
                $outcome['input_tokens'] + $outcome['output_tokens'],
                $current->created_at?->toDateString(),
            );
            $current->forceFill($outcome)->save();

            return true;
        });
    }

    /**
     * Fail an unfinished run and release its token reservation exactly once.
     */
    public function abandon(int $runId, string $errorCode): bool
    {
        return DB::transaction(function () use ($runId, $errorCode): bool {
            $run = AiRun::query()->whereKey($runId)->lockForUpdate()->first();
            if ($run === null || ! in_array($run->status, ['queued', 'running'], true)) {
                return false;
            }

            $user = User::withTrashed()->find($run->user_id);
            if ($user !== null) {
                $this->reconcileBudget($user, $run->reserved_tokens, 0, $run->created_at?->toDateString());
            }

            $run->forceFill([
                'status' => 'failed',
                'error_code' => $errorCode,
                'result' => null,
            ])->save();

            return true;
        });
    }

    /**
     * Fail runs whose worker died. The job timeout is 90 seconds, so any run still
     * unfinished two minutes after its deadline can no longer be executing.
     */
    public function failStale(): int
    {
        return AiRun::query()
            ->whereIn('status', ['queued', 'running'])
            ->where('deadline_at', '<', now()->subMinutes(2))
            ->limit(500)
            ->pluck('id')
            ->filter(fn ($id): bool => $this->abandon((int) $id, 'deadline_exceeded'))
            ->count();
    }

    public function purgeCacheForUser(User $user): void
    {
        AiResponseCache::query()->where('user_id', $user->id)->delete();
    }

    public function reserveBudget(User $user, int $tokens): void
    {
        $today = now()->toDateString();

        $globalCap = max(1, (int) config('vibekit.ai.daily_global_cap', self::DAILY_GLOBAL_CAP));
        $userCap = max(1, (int) config('vibekit.ai.daily_user_cap', self::DAILY_USER_CAP));

        foreach ([['global', $globalCap], ['user:'.$user->id, $userCap]] as [$scope, $limit]) {
            AiTokenBudget::query()->insertOrIgnore([
                'scope' => $scope,
                'budget_date' => $today,
                'tokens_reserved' => 0,
                'tokens_used' => 0,
                'daily_limit' => $limit,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $budget = AiTokenBudget::query()
                ->where('scope', $scope)
                ->where('budget_date', $today)
                ->lockForUpdate()
                ->firstOrFail();

            if (($budget->tokens_reserved + $budget->tokens_used + $tokens) > $budget->daily_limit) {
                throw new ApiException(429, 'quota_exceeded', 'Daily AI token budget exceeded.', headers: ['Retry-After' => '3600']);
            }

            $budget->increment('tokens_reserved', $tokens);
        }
    }

    public function reconcileBudget(User $user, int $reserved, int $actual, ?string $budgetDate = null): void
    {
        $targetDate = $budgetDate ?? now()->toDateString();

        DB::transaction(function () use ($user, $targetDate, $reserved, $actual): void {
            foreach (['global', 'user:'.$user->id] as $scope) {
                $budget = AiTokenBudget::query()
                    ->where('scope', $scope)
                    ->where('budget_date', $targetDate)
                    ->lockForUpdate()
                    ->first();

                if ($budget !== null) {
                    $newReserved = max(0, $budget->tokens_reserved - $reserved);
                    $budget->forceFill([
                        'tokens_reserved' => $newReserved,
                        'tokens_used' => $budget->tokens_used + max(0, $actual),
                    ])->save();
                }
            }
        });
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    private function loadHistory(User $user, string $promptKey, ?string $conversationId): array
    {
        if ($conversationId === null || trim($conversationId) === '') {
            return [];
        }

        $rows = AiConversationMessage::query()
            ->where('user_id', $user->id)
            ->where('prompt_key', $promptKey)
            ->where('conversation_id', trim($conversationId))
            ->orderByDesc('id')
            ->limit(max(0, (int) config('vibekit.ai.max_history_exchanges', self::MAX_HISTORY_EXCHANGES)) * 2)
            ->get()
            ->reverse()
            ->values();

        $history = [];
        foreach ($rows as $row) {
            try {
                $history[] = [
                    'role' => $row->role,
                    'content' => Crypt::decryptString($row->content_ciphertext),
                ];
            } catch (\Throwable) {
                // Skip undecryptable legacy entry
            }
        }

        return $history;
    }

    private function corpusEpoch(User $user): string
    {
        $docs = KbDocument::query()
            ->whereNotNull('active_revision_id')
            ->where('visibility', '!=', 'hidden')
            ->where(function ($q) use ($user): void {
                $q->where('visibility', 'global')
                    ->orWhere(fn ($pq) => $pq->where('visibility', 'private')->where('owner_id', $user->id));
            })
            ->orderBy('id')
            ->get(['id', 'active_revision_id']);

        return hash('sha256', (string) json_encode($docs->toArray()));
    }

    /**
     * @param  list<array{role: string, content: string}>  $history
     */
    private function computeCacheKey(
        User $user,
        AiPromptVersion $version,
        string $normalizedInput,
        array $history,
        string $corpusEpoch,
    ): string {
        return hash('sha256', (string) json_encode([
            'u' => $user->id,
            'pv' => $version->id,
            'm' => $version->model,
            'ce' => $corpusEpoch,
            'h' => $history,
            'i' => $normalizedInput,
        ]));
    }

    private function hasEligibleDocuments(User $user): bool
    {
        return KbDocument::query()
            ->whereNotNull('active_revision_id')
            ->where('visibility', '!=', 'hidden')
            ->where(function ($q) use ($user): void {
                $q->where('visibility', 'global')
                    ->orWhere(fn ($pq) => $pq->where('visibility', 'private')->where('owner_id', $user->id));
            })
            ->exists();
    }

    /**
     * The most this run can use, so runs side by side cannot pass the daily limit before they are settled.
     *
     * @param  list<array{role: string, content: string}>  $history
     */
    private function estimateRunTokens(User $user, AiPromptVersion $version, string $input, array $history): int
    {
        $instructions = $version->system_prompt.self::CORRECTION;
        $required = $this->estimateTokens($instructions.$this->buildDelimitedPromptInput($input, [], []));
        $wanted = $this->estimateTokens($instructions.$this->buildDelimitedPromptInput($input, $history, []))
            + ($this->hasEligibleDocuments($user) ? KbRetrievalService::MAX_CONTEXT_TOKENS : 0);

        // Optional parts are trimmed to the ceiling. Instructions and input never are.
        $prompt = max($required, min(self::MAX_PROMPT_TOKENS, $wanted));

        return self::MAX_PROVIDER_CALLS * ($prompt + $this->maxOutputTokens());
    }

    private function maxOutputTokens(): int
    {
        return max(1, (int) config('vibekit.ai.max_output_tokens', self::MAX_OUTPUT_TOKENS));
    }

    /** About four characters per token in English. Counting bytes keeps the estimate high enough for other scripts. */
    private function estimateTokens(string $text): int
    {
        return (int) ceil(strlen($text) / 4);
    }

    /**
     * Fit the prompt under the ceiling by dropping the least relevant context first, then the oldest history.
     *
     * @param  list<array{role: string, content: string}>  $history
     * @param  list<array{chunk_id: int, document_id: int, title: string, content: string, similarity: float, token_count: int}>  $context
     */
    private function buildBoundedPromptInput(string $systemPrompt, string $inputText, array $history, array $context): string
    {
        while (true) {
            $prompt = $this->buildDelimitedPromptInput($inputText, $history, $context);
            $fits = $this->estimateTokens($systemPrompt.self::CORRECTION.$prompt) <= self::MAX_PROMPT_TOKENS;

            if ($fits || ($context === [] && $history === [])) {
                return $prompt;
            }

            if ($context !== []) {
                array_pop($context);
            } else {
                // A question and its answer are dropped together.
                $history = array_slice($history, 2);
            }
        }
    }

    /**
     * @param  list<array{role: string, content: string}>  $history
     * @param  list<array{chunk_id: int, document_id: int, title: string, content: string, similarity: float, token_count: int}>  $context
     */
    private function buildDelimitedPromptInput(string $inputText, array $history, array $context): string
    {
        $escapeTags = static fn (string $text): string => str_replace(['<', '>'], ['&lt;', '&gt;'], $text);
        $parts = [];

        if ($context !== []) {
            $ctxText = array_map(
                static fn (array $c): string => '['.$escapeTags($c['title'])."]\n".$escapeTags($c['content']),
                $context,
            );
            $parts[] = "<retrieved_context>\n".implode("\n---\n", $ctxText)."\n</retrieved_context>";
        }

        if ($history !== []) {
            $histText = array_map(
                static fn (array $h): string => "{$h['role']}: ".$escapeTags($h['content']),
                $history,
            );
            $parts[] = "<conversation_history>\n".implode("\n", $histText)."\n</conversation_history>";
        }

        $parts[] = "<user_input>\n".$escapeTags($inputText)."\n</user_input>";

        return implode("\n\n", $parts);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    private function decodeAndValidate(string $rawText, array $schema): ?array
    {
        if (strlen($rawText) > 65536) {
            return null;
        }

        try {
            $decoded = json_decode($rawText, true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        if (! is_array($decoded) || array_is_list($decoded)) {
            return null;
        }

        /** @var list<string> $required */
        $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];
        foreach ($required as $field) {
            if (! array_key_exists($field, $decoded)) {
                return null;
            }
        }

        /** @var array<string, array<string, mixed>> $properties */
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        foreach ($decoded as $key => $value) {
            if (! array_key_exists($key, $properties)) {
                if (($schema['additionalProperties'] ?? true) === false) {
                    return null;
                }

                continue;
            }

            $expectedType = $properties[$key]['type'] ?? null;
            if ($expectedType === 'string' && ! is_string($value)) {
                return null;
            }
            if ($expectedType === 'integer' && ! is_int($value)) {
                return null;
            }
            if ($expectedType === 'boolean' && ! is_bool($value)) {
                return null;
            }
            if ($expectedType === 'array' && ! is_array($value)) {
                return null;
            }
        }

        return $decoded;
    }

    private function normalizeAndValidateInput(string $input): string
    {
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $input) === 1) {
            throw ValidationException::withMessages(['input' => ['Input contains invalid control characters.']]);
        }

        $trimmed = trim($input);
        $maxInputChars = max(1, (int) config('vibekit.ai.max_input_chars', self::MAX_INPUT_CHARS));
        if ($trimmed === '' || mb_strlen($trimmed, 'UTF-8') > $maxInputChars) {
            throw ValidationException::withMessages(['input' => ['Input must be between 1 and 8000 characters.']]);
        }

        return $trimmed;
    }
}
