<?php

namespace App\Services;

use App\Contracts\GeminiClientInterface;
use App\Jobs\ExecuteAiRunJob;
use App\Models\AiPromptVersion;
use App\Models\AiRun;
use App\Models\AiTokenBudget;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AiRunService
{
    public const DAILY_USER_CAP = 50_000;

    public const DAILY_GLOBAL_CAP = 1_000_000;

    public const MAX_INPUT_CHARS = 8_000;

    public const MAX_OUTPUT_TOKENS = 1_024;

    public function __construct(
        private readonly RuntimeSettingsService $settings,
        private readonly AiPromptService $prompts,
        private readonly GeminiClientInterface $gemini,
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

        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $existing = AiRun::query()
                ->where('user_id', $user->id)
                ->where('idempotency_key', trim($idempotencyKey))
                ->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        $version = $this->prompts->latestPublished($promptKey);
        if (! $version instanceof AiPromptVersion) {
            throw ValidationException::withMessages(['prompt_key' => ['Prompt key is not published or enabled.']]);
        }

        $estimatedTokens = min(8192, (int) ceil(mb_strlen($normalizedInput, 'UTF-8') / 4) + self::MAX_OUTPUT_TOKENS);

        $run = DB::transaction(function () use ($user, $version, $normalizedInput, $conversationId, $idempotencyKey, $estimatedTokens): AiRun {
            $this->reserveBudget($user, $estimatedTokens);

            $run = AiRun::query()->create([
                'user_id' => $user->id,
                'prompt_id' => $version->prompt_id,
                'prompt_version_id' => $version->id,
                'conversation_id' => $conversationId,
                'idempotency_key' => $idempotencyKey !== null && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : null,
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

    public function execute(AiRun $run): AiRun
    {
        if (! in_array($run->status, ['queued', 'running'], true)) {
            return $run;
        }

        $user = $run->user;
        $version = $run->promptVersion;
        if ($user === null || ! $user->isActive() || ! $this->settings->flag('flag_ai_enabled') || $version === null) {
            $run->forceFill([
                'status' => 'failed',
                'error_code' => 'unavailable',
                'result' => null,
            ])->save();

            return $run->refresh();
        }

        if ($run->deadline_at !== null && $run->deadline_at->isPast()) {
            $run->forceFill([
                'status' => 'failed',
                'error_code' => 'deadline_exceeded',
                'result' => null,
            ])->save();

            return $run->refresh();
        }

        $run->forceFill(['status' => 'running'])->save();
        $start = hrtime(true);
        $totalInputTokens = 0;
        $totalOutputTokens = 0;

        try {
            $delimitedInput = "<user_input>\n{$run->input_text}\n</user_input>";
            $response = $this->gemini->generateStructured(
                model: $version->model,
                systemPrompt: $version->system_prompt,
                userInput: $delimitedInput,
                responseSchema: $version->response_schema,
                maxOutputTokens: self::MAX_OUTPUT_TOKENS,
            );

            $totalInputTokens += $response['input_tokens'];
            $totalOutputTokens += $response['output_tokens'];

            $decoded = $this->decodeAndValidate($response['raw_text'], $version->response_schema);

            // One bounded corrective retry on invalid JSON/schema output
            if ($decoded === null) {
                $retryResponse = $this->gemini->generateStructured(
                    model: $version->model,
                    systemPrompt: $version->system_prompt."\nYour previous response was invalid JSON or failed schema validation. Return ONLY valid JSON matching the schema.",
                    userInput: $delimitedInput,
                    responseSchema: $version->response_schema,
                    maxOutputTokens: self::MAX_OUTPUT_TOKENS,
                );
                $totalInputTokens += $retryResponse['input_tokens'];
                $totalOutputTokens += $retryResponse['output_tokens'];
                $decoded = $this->decodeAndValidate($retryResponse['raw_text'], $version->response_schema);
            }

            $latencyMs = (int) round((hrtime(true) - $start) / 1_000_000);

            if ($decoded === null) {
                $this->reconcileBudget($user, $run->reserved_tokens, $totalInputTokens + $totalOutputTokens);
                $run->forceFill([
                    'status' => 'failed',
                    'error_code' => 'invalid_model_output',
                    'result' => null,
                    'input_tokens' => $totalInputTokens,
                    'output_tokens' => $totalOutputTokens,
                    'latency_ms' => $latencyMs,
                ])->save();

                return $run->refresh();
            }

            $this->reconcileBudget($user, $run->reserved_tokens, $totalInputTokens + $totalOutputTokens);
            $run->forceFill([
                'status' => 'succeeded',
                'result' => $decoded,
                'error_code' => null,
                'input_tokens' => $totalInputTokens,
                'output_tokens' => $totalOutputTokens,
                'latency_ms' => $latencyMs,
            ])->save();

            return $run->refresh();
        } catch (\Throwable) {
            $latencyMs = (int) round((hrtime(true) - $start) / 1_000_000);
            $this->reconcileBudget($user, $run->reserved_tokens, $run->reserved_tokens);

            $run->forceFill([
                'status' => 'failed',
                'error_code' => 'provider_error',
                'result' => null,
                'latency_ms' => $latencyMs,
            ])->save();

            return $run->refresh();
        }
    }

    public function reserveBudget(User $user, int $tokens): void
    {
        $today = now()->toDateString();

        foreach ([['global', self::DAILY_GLOBAL_CAP], ['user:'.$user->id, self::DAILY_USER_CAP]] as [$scope, $limit]) {
            $budget = AiTokenBudget::query()
                ->where('scope', $scope)
                ->where('budget_date', $today)
                ->lockForUpdate()
                ->first();

            if ($budget === null) {
                $budget = AiTokenBudget::query()->create([
                    'scope' => $scope,
                    'budget_date' => $today,
                    'tokens_reserved' => 0,
                    'tokens_used' => 0,
                    'daily_limit' => $limit,
                ]);
            }

            if (($budget->tokens_reserved + $budget->tokens_used + $tokens) > $budget->daily_limit) {
                throw new ApiException(429, 'quota_exceeded', 'Daily AI token budget exceeded.', headers: ['Retry-After' => '3600']);
            }

            $budget->increment('tokens_reserved', $tokens);
        }
    }

    public function reconcileBudget(User $user, int $reserved, int $actual): void
    {
        $today = now()->toDateString();

        DB::transaction(function () use ($user, $today, $reserved, $actual): void {
            foreach (['global', 'user:'.$user->id] as $scope) {
                $budget = AiTokenBudget::query()
                    ->where('scope', $scope)
                    ->where('budget_date', $today)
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
        if ($trimmed === '' || mb_strlen($trimmed, 'UTF-8') > self::MAX_INPUT_CHARS) {
            throw ValidationException::withMessages(['input' => ['Input must be between 1 and 8000 characters.']]);
        }

        return $trimmed;
    }
}
