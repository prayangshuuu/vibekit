<?php

namespace Tests\Feature;

use App\Contracts\GeminiClientInterface;
use App\Enums\UserRole;
use App\Models\AiConversationMessage;
use App\Models\AiRun;
use App\Models\KbDocument;
use App\Models\User;
use App\Services\AiPromptService;
use App\Services\AiRunService;
use App\Services\KbIngestionService;
use App\Services\RuntimeSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AiRagCacheAndHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_cache_cross_user_isolation_rag_invalidation_and_encrypted_history(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value, 'email_verified_at' => now()]);
        $userA = User::factory()->create(['email_verified_at' => now()]);
        $userB = User::factory()->create(['email_verified_at' => now()]);

        $settings = app(RuntimeSettingsService::class);
        $settings->set('gemini_api_key', 'test-key', $admin, 'Test', sudoConfirmed: true);
        $settings->set('flag_ai_enabled', true, $admin, 'Enable AI', sudoConfirmed: true);

        $prompts = app(AiPromptService::class);
        $prompt = $prompts->upsertPrompt('rag.qa', 'RAG QA');
        $prompts->publish($prompts->createDraft($prompt, 'Answer concisely.', [
            'type' => 'object',
            'properties' => ['answer' => ['type' => 'string']],
            'required' => ['answer'],
        ]), $admin);

        $spy = new class implements GeminiClientInterface
        {
            public int $generateCalls = 0;

            public string $lastUserInput = '';

            public function generateStructured(string $model, string $systemPrompt, string $userInput, array $responseSchema, int $maxOutputTokens = 1024): array
            {
                $this->generateCalls++;
                $this->lastUserInput = $userInput;

                return [
                    'raw_text' => '{"answer":"Resolved from AI"}',
                    'input_tokens' => 30,
                    'output_tokens' => 10,
                ];
            }

            public function embedText(string $model, string $text, string $taskType = 'RETRIEVAL_DOCUMENT', int $dimensions = 768): array
            {
                $vec = array_fill(0, $dimensions, 0.0);
                $vec[0] = 1.0;

                return $vec;
            }
        };
        $this->app->instance(GeminiClientInterface::class, $spy);

        // User A run 1 (no conversation_id -> history stays empty so second call hits cache)
        $r1 = $this->actingAs($userA)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/ai/runs', [
                'prompt_key' => 'rag.qa',
                'input' => 'What is our refund window?',
            ])
            ->assertStatus(202);

        $this->assertSame(1, $spy->generateCalls);
        $this->assertFalse((bool) $r1->json('data.cache_hit'));

        // User A identical run 2 -> private cache hit (zero provider calls, separate AiRun row)
        $r2 = $this->actingAs($userA)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/ai/runs', [
                'prompt_key' => 'rag.qa',
                'input' => 'What is our refund window?',
            ])
            ->assertStatus(202);

        $this->assertSame(1, $spy->generateCalls);
        $this->assertNotSame($r1->json('data.id'), $r2->json('data.id'));
        $this->assertTrue((bool) $r2->json('data.cache_hit'));
        $this->assertSame(0, $r2->json('data.input_tokens'));

        // Cross-user isolation: User B gets a cache miss and cannot read User A's run
        $this->actingAs($userB)
            ->withHeader('Referer', (string) config('app.url'))
            ->getJson('/api/v1/ai/runs/'.$r1->json('data.id'))
            ->assertNotFound();

        $rB = $this->actingAs($userB)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/ai/runs', [
                'prompt_key' => 'rag.qa',
                'input' => 'What is our refund window?',
            ])
            ->assertStatus(202);

        $this->assertFalse((bool) $rB->json('data.cache_hit'));
        $this->assertSame(2, $spy->generateCalls);

        // Activating a new KB document invalidates corpus epoch -> User A misses cache and gets RAG context
        $doc = KbDocument::query()->create(['owner_id' => null, 'title' => 'Refund Policy', 'visibility' => 'global']);
        app(KbIngestionService::class)->ingestText($doc, 'Refunds are available within 30 days.');

        $r3 = $this->actingAs($userA)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/ai/runs', [
                'prompt_key' => 'rag.qa',
                'input' => 'What is our refund window?',
            ])
            ->assertStatus(202);

        $this->assertFalse((bool) $r3->json('data.cache_hit'));
        $this->assertSame(3, $spy->generateCalls);
        if (in_array(DB::getDriverName(), ['pgsql', 'mariadb'], true)) {
            // Vector retrieval needs pgvector; the SQLite test connection returns no context.
            $this->assertStringContainsString('<retrieved_context>', $spy->lastUserInput);
            $this->assertStringContainsString('Refunds are available within 30 days.', $spy->lastUserInput);
        }

        // Conversation history is encrypted at rest and included in subsequent turn
        $this->actingAs($userA)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/ai/runs', [
                'prompt_key' => 'rag.qa',
                'input' => 'First question',
                'conversation_id' => 'thread-9',
            ])
            ->assertStatus(202);

        $msg = AiConversationMessage::query()->where('conversation_id', 'thread-9')->firstOrFail();
        $this->assertNotSame('First question', $msg->content_ciphertext);
        $this->assertSame('First question', Crypt::decryptString($msg->content_ciphertext));

        $this->actingAs($userA)
            ->withHeader('Referer', (string) config('app.url'))
            ->postJson('/api/v1/ai/runs', [
                'prompt_key' => 'rag.qa',
                'input' => 'Follow-up question',
                'conversation_id' => 'thread-9',
            ])
            ->assertStatus(202);

        $this->assertStringContainsString('<conversation_history>', $spy->lastUserInput);
        $this->assertStringContainsString('First question', $spy->lastUserInput);
    }

    public function test_queued_disable_aborts_execution_before_provider_call(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value, 'email_verified_at' => now()]);
        $user = User::factory()->create(['email_verified_at' => now()]);

        $settings = app(RuntimeSettingsService::class);
        $settings->set('gemini_api_key', 'test-key', $admin, 'Test', sudoConfirmed: true);
        $settings->set('flag_ai_enabled', true, $admin, 'Enable AI', sudoConfirmed: true);

        $prompts = app(AiPromptService::class);
        $prompt = $prompts->upsertPrompt('disable.check', 'Disable Check');
        $version = $prompts->publish($prompts->createDraft($prompt, 'Respond.', [
            'type' => 'object',
            'properties' => ['ok' => ['type' => 'boolean']],
            'required' => ['ok'],
        ]), $admin);

        $run = AiRun::query()->create([
            'user_id' => $user->id,
            'prompt_id' => $prompt->id,
            'prompt_version_id' => $version->id,
            'input_text' => 'Queued before disable',
            'status' => 'queued',
            'model' => $version->model,
            'reserved_tokens' => 100,
        ]);

        $settings->set('flag_ai_enabled', false, $admin, 'Disable AI', sudoConfirmed: true);

        $executed = app(AiRunService::class)->execute($run);
        $this->assertSame('failed', $executed->status);
        $this->assertSame('unavailable', $executed->error_code);
    }
}
