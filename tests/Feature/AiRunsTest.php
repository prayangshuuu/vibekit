<?php

namespace Tests\Feature;

use App\Contracts\GeminiClientInterface;
use App\Enums\UserRole;
use App\Models\AiConversationMessage;
use App\Models\AiRun;
use App\Models\AiTokenBudget;
use App\Models\User;
use App\Services\AiPromptService;
use App\Services\AiRunService;
use App\Services\RuntimeSettingsService;
use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Tests\TestCase;

class AiRunsTest extends TestCase
{
    use RefreshDatabase;

    private function enableAi(User $admin): void
    {
        $settings = app(RuntimeSettingsService::class);
        $settings->set('gemini_api_key', 'test-gemini-key', $admin, 'Test key', sudoConfirmed: true);
        $settings->set('flag_ai_enabled', true, $admin, 'Enable AI', sudoConfirmed: true);
    }

    public function test_prompt_immutability_and_valid_structured_ai_run(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value, 'email_verified_at' => now()]);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->enableAi($admin);

        $prompts = app(AiPromptService::class);
        $prompt = $prompts->upsertPrompt('support.triage', 'Support Triage');
        $draft = $prompts->createDraft(
            prompt: $prompt,
            systemPrompt: 'Classify the support message.',
            responseSchema: [
                'type' => 'object',
                'properties' => [
                    'category' => ['type' => 'string'],
                    'urgent' => ['type' => 'boolean'],
                ],
                'required' => ['category', 'urgent'],
                'additionalProperties' => false,
            ],
        );

        $published = $prompts->publish($draft, $admin);

        // Published version is immutable
        try {
            $prompts->updateDraft($published, 'Mutated', $published->response_schema);
            $this->fail('Expected immutable_prompt_version exception');
        } catch (ApiException $e) {
            $this->assertSame(409, $e->statusCode);
        }

        $this->app->instance(GeminiClientInterface::class, new class implements GeminiClientInterface
        {
            public function generateStructured(string $model, string $systemPrompt, string $userInput, array $responseSchema, int $maxOutputTokens = 1024): array
            {
                return [
                    'raw_text' => '{"category":"billing","urgent":true}',
                    'input_tokens' => 42,
                    'output_tokens' => 12,
                ];
            }

            public function embedText(string $model, string $text, string $taskType = 'RETRIEVAL_DOCUMENT', int $dimensions = 768): array
            {
                return array_fill(0, $dimensions, 0.1);
            }
        });

        // Submit with Idempotency-Key
        $res1 = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->withHeader('Idempotency-Key', 'run-key-1')
            ->postJson('/api/v1/ai/runs', [
                'prompt_key' => 'support.triage',
                'input' => 'My invoice failed to charge.',
                'conversation_id' => 'conv-1',
            ])
            ->assertStatus(202);

        $runId = $res1->json('data.id');
        $res1->assertHeader('Location', route('api.v1.ai.runs.show', ['run' => $runId]));

        // Duplicate idempotent submission returns same run
        $res2 = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->withHeader('Idempotency-Key', 'run-key-1')
            ->postJson('/api/v1/ai/runs', [
                'prompt_key' => 'support.triage',
                'input' => 'My invoice failed to charge.',
            ])
            ->assertStatus(202);

        $this->assertSame($runId, $res2->json('data.id'));

        // Poll result
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson("/api/v1/ai/runs/{$runId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.result.category', 'billing')
            ->assertJsonPath('data.result.urgent', true)
            ->assertJsonPath('data.input_tokens', 42)
            ->assertJsonPath('data.output_tokens', 12);
    }

    public function test_budget_reservation_covers_the_whole_prompt_and_long_history_is_trimmed(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $user = User::factory()->create();
        $this->enableAi($admin);
        $prompts = app(AiPromptService::class);
        $prompts->publish($prompts->createDraft($prompts->upsertPrompt('chat', 'Chat'), str_repeat('Rule. ', 400), [
            'type' => 'object',
            'properties' => ['ok' => ['type' => 'boolean']],
            'required' => ['ok'],
        ]), $admin);
        foreach (range(1, 6) as $exchange) {
            foreach (['user', 'assistant'] as $role) {
                AiConversationMessage::query()->create([
                    'user_id' => $user->id,
                    'prompt_key' => 'chat',
                    'conversation_id' => 'long',
                    'role' => $role,
                    'content_ciphertext' => Crypt::encryptString("exchange-{$exchange} ".str_repeat('x', 7_000)),
                ]);
            }
        }

        $sent = '';
        $this->mock(GeminiClientInterface::class)->shouldReceive('generateStructured')->once()
            ->andReturnUsing(function (string $model, string $systemPrompt, string $userInput) use (&$sent): array {
                $sent = $systemPrompt.$userInput;

                return ['raw_text' => '{"ok":true}', 'input_tokens' => 8_000, 'output_tokens' => 10];
            });

        $run = app(AiRunService::class)->submit($user, 'chat', 'The question', 'long')->refresh();

        $this->assertSame('succeeded', $run->status);
        $this->assertLessThanOrEqual(AiRunService::MAX_PROMPT_TOKENS * 4, strlen($sent));
        $this->assertStringContainsString('The question', $sent);
        $this->assertStringContainsString('exchange-6', $sent);
        $this->assertStringNotContainsString('exchange-1 ', $sent);
        // Two calls, each with a full prompt and a full answer.
        $this->assertSame(2 * (AiRunService::MAX_PROMPT_TOKENS + AiRunService::MAX_OUTPUT_TOKENS), $run->reserved_tokens);
    }

    public function test_invalid_json_retries_once_and_never_persists_invalid_result(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value, 'email_verified_at' => now()]);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->enableAi($admin);

        $prompts = app(AiPromptService::class);
        $prompt = $prompts->upsertPrompt('strict.json', 'Strict JSON');
        $prompts->publish($prompts->createDraft($prompt, 'Return JSON.', [
            'type' => 'object',
            'properties' => ['answer' => ['type' => 'string']],
            'required' => ['answer'],
        ]), $admin);

        $this->app->instance(GeminiClientInterface::class, new class implements GeminiClientInterface
        {
            public int $calls = 0;

            public function generateStructured(string $model, string $systemPrompt, string $userInput, array $responseSchema, int $maxOutputTokens = 1024): array
            {
                $this->calls++;

                return [
                    'raw_text' => 'NOT VALID JSON {{{',
                    'input_tokens' => 10,
                    'output_tokens' => 5,
                ];
            }

            public function embedText(string $model, string $text, string $taskType = 'RETRIEVAL_DOCUMENT', int $dimensions = 768): array
            {
                return [];
            }
        });

        $res = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/ai/runs', [
                'prompt_key' => 'strict.json',
                'input' => 'Test invalid output',
            ])
            ->assertStatus(202);

        $run = AiRun::query()->findOrFail($res->json('data.id'));
        $this->assertSame('failed', $run->status);
        $this->assertSame('invalid_model_output', $run->error_code);
        $this->assertNull($run->result);
        // 1 initial + 1 bounded retry = 20 input tokens
        $this->assertSame(20, $run->input_tokens);
    }

    public function test_provider_failure_quota_exceeded_and_disabled_feature(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value, 'email_verified_at' => now()]);
        $user = User::factory()->create(['email_verified_at' => now()]);

        // Disabled feature returns 403
        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/ai/runs', [
                'prompt_key' => 'any',
                'input' => 'Hello',
            ])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'feature_disabled');

        $this->enableAi($admin);
        $prompts = app(AiPromptService::class);
        $prompt = $prompts->upsertPrompt('fail.test', 'Fail Test');
        $prompts->publish($prompts->createDraft($prompt, 'Respond.', [
            'type' => 'object',
            'properties' => ['ok' => ['type' => 'boolean']],
            'required' => ['ok'],
        ]), $admin);

        // Provider failure stores terminal failed state
        $this->app->instance(GeminiClientInterface::class, new class implements GeminiClientInterface
        {
            public function generateStructured(string $model, string $systemPrompt, string $userInput, array $responseSchema, int $maxOutputTokens = 1024): array
            {
                throw new RuntimeException('Provider 503');
            }

            public function embedText(string $model, string $text, string $taskType = 'RETRIEVAL_DOCUMENT', int $dimensions = 768): array
            {
                return [];
            }
        });

        $res = $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/ai/runs', [
                'prompt_key' => 'fail.test',
                'input' => 'Trigger failure',
            ])
            ->assertStatus(202);

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/ai/runs/'.$res->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error_code', 'provider_error');

        // Exhaust user daily budget -> 429 quota_exceeded
        AiTokenBudget::query()
            ->where('scope', 'user:'.$user->id)
            ->update(['tokens_used' => 50_000]);

        $this->actingAs($user)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/ai/runs', [
                'prompt_key' => 'fail.test',
                'input' => 'Over budget',
            ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'quota_exceeded');
    }
}
