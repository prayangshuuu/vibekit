<?php

namespace Tests\Feature;

use App\Contracts\GeminiClientInterface;
use App\Enums\UserRole;
use App\Models\AccountDeletion;
use App\Models\AiConversationMessage;
use App\Models\AiPrompt;
use App\Models\AiPromptVersion;
use App\Models\AiRun;
use App\Models\AiTokenBudget;
use App\Models\OauthIdentity;
use App\Models\SignInEvent;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\AiPromptService;
use App\Services\AiRunService;
use App\Services\PrivacyService;
use App\Services\RuntimeSettingsService;
use App\Services\WebhookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SecurityHardeningRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_egress_rejects_bracketed_ipv6_loopback_and_link_local(): void
    {
        /** @var WebhookService $webhooks */
        $webhooks = app(WebhookService::class);

        foreach (['https://[::1]/hook', 'https://[fe80::1]/hook'] as $url) {
            try {
                $webhooks->validateDestinationUrl($url);
                $this->fail("Expected ValidationException for {$url}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('url', $e->errors());
            }
        }
    }

    public function test_sudo_endpoint_is_rate_limited(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CorrectPass!123'),
            'email_verified_at' => now(),
        ]);

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($user)
                ->post('/sudo', ['password' => 'wrong-password'])
                ->assertSessionHasErrors('password');
        }

        $this->actingAs($user)
            ->post('/sudo', ['password' => 'wrong-password'])
            ->assertStatus(429);
    }

    public function test_sign_up_and_password_reset_are_limited_per_address(): void
    {
        foreach (['/register', '/forgot-password', '/reset-password'] as $path) {
            for ($i = 0; $i < 10; $i++) {
                $this->assertNotSame(429, $this->post($path, ['email' => "person{$i}@example.com"])->status());
            }

            $this->post($path, ['email' => 'another@example.com'])->assertStatus(429);
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post($path, ['email' => 'x@example.com'])->assertRedirect();
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
            $this->get('/login')->assertOk();
        }
    }

    public function test_gdpr_purge_scrubs_secondary_pii_and_allows_email_reregistration(): void
    {
        $user = User::factory()->create([
            'email' => 'reuse@example.com',
            'email_normalized' => 'reuse@example.com',
        ]);

        $ticket = SupportTicket::query()->create([
            'user_id' => $user->id,
            'subject' => 'Help',
            'status' => 'open',
            'priority' => 'normal',
        ]);
        $msg = SupportMessage::query()->create([
            'ticket_id' => $ticket->id,
            'sender_id' => $user->id,
            'body' => 'Sensitive PII message',
            'is_internal' => false,
        ]);

        $signIn = SignInEvent::query()->create([
            'user_id' => $user->id,
            'method' => 'password',
            'status' => 'succeeded',
            'ip_address' => '203.0.113.10',
            'device' => 'Desktop',
            'browser' => 'TestBrowser',
            'occurred_at' => now(),
        ]);

        OauthIdentity::query()->create([
            'user_id' => $user->id,
            'provider_key' => 'google',
            'provider_subject' => 'sub-123',
            'linked_at' => now(),
        ]);

        $prompt = AiPrompt::query()->create(['key' => 'p1-test', 'name' => 'Test']);
        $version = AiPromptVersion::query()->create([
            'prompt_id' => $prompt->id,
            'version' => 1,
            'model' => 'gemini-2.5-flash',
            'system_prompt' => 'Test',
            'response_schema' => ['type' => 'object'],
            'status' => 'published',
            'published_at' => now(),
        ]);

        $run = AiRun::query()->create([
            'user_id' => $user->id,
            'prompt_id' => $prompt->id,
            'prompt_version_id' => $version->id,
            'model' => 'gemini-2.5-flash',
            'idempotency_key' => 'p1-idem-1',
            'status' => 'succeeded',
            'input_text' => 'Private user prompt',
            'result' => ['answer' => 'secret'],
            'conversation_id' => 'conv-1',
            'reserved_tokens' => 100,
        ]);

        AiConversationMessage::query()->create([
            'user_id' => $user->id,
            'prompt_key' => 'p1-test',
            'conversation_id' => 'conv-1',
            'role' => 'user',
            'content_ciphertext' => Crypt::encryptString('Private user prompt'),
        ]);

        $deletion = AccountDeletion::query()->create([
            'user_id' => $user->id,
            'status' => 'grace',
            'requested_at' => now()->subDays(15),
            'purge_after' => now()->subMinute(),
        ]);

        app(PrivacyService::class)->purge($deletion);

        $this->assertSame('[deleted]', $msg->fresh()->body);
        $this->assertNull($signIn->fresh()->ip_address);
        $this->assertNull($signIn->fresh()->device);
        $this->assertNull($signIn->fresh()->browser);
        $this->assertDatabaseMissing('oauth_identities', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('ai_conversation_messages', ['user_id' => $user->id]);
        $this->assertSame('[redacted]', $run->fresh()->input_text);
        $this->assertNull($run->fresh()->result);

        // Partial unique index allows re-registering the same normalized email after purge
        $newUser = User::factory()->create([
            'email' => 'reuse@example.com',
            'email_normalized' => 'reuse@example.com',
        ]);
        $this->assertNotSame($user->id, $newUser->id);
    }

    public function test_ai_unexpected_exception_releases_reserved_tokens(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value, 'email_verified_at' => now()]);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $settings = app(RuntimeSettingsService::class);
        $settings->set('gemini_api_key', 'test-gemini-key', $admin, 'Set Gemini key', sudoConfirmed: true);
        $settings->set('flag_ai_enabled', true, $admin, 'Enable AI', sudoConfirmed: true);

        $prompts = app(AiPromptService::class);
        $prompt = $prompts->upsertPrompt('crash-test', 'Crash');
        $draft = $prompts->createDraft(
            prompt: $prompt,
            systemPrompt: 'Test',
            responseSchema: ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']]],
        );
        $prompts->publish($draft, $admin);

        $this->app->bind(GeminiClientInterface::class, static fn () => new class implements GeminiClientInterface
        {
            public function generateStructured(
                string $model,
                string $systemPrompt,
                string $userInput,
                array $responseSchema,
                int $maxOutputTokens = 1024,
            ): array {
                throw new \RuntimeException('Simulated network crash');
            }

            public function embedText(
                string $model,
                string $text,
                string $taskType = 'RETRIEVAL_DOCUMENT',
                int $dimensions = 768,
            ): array {
                return array_fill(0, $dimensions, 0.0);
            }
        });

        /** @var AiRunService $runs */
        $runs = app(AiRunService::class);
        $run = $runs->submit($user, 'crash-test', 'hello');
        $run = $runs->execute($run);
        $this->assertSame('failed', $run->status);

        $userBudget = AiTokenBudget::query()
            ->where('scope', 'user:'.$user->id)
            ->first();
        $this->assertNotNull($userBudget);
        $this->assertSame(0, $userBudget->tokens_reserved);
        $this->assertSame(0, $userBudget->tokens_used);
    }

    public function test_openapi_public_endpoints_have_empty_security(): void
    {
        Artisan::call('openapi:validate');
        $spec = json_decode((string) file_get_contents(storage_path('app/openapi/v1.json')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([], $spec['paths']['/v1/branding']['get']['security'] ?? null);
        $this->assertSame([], $spec['paths']['/v1/faq']['get']['security'] ?? null);
    }
}
