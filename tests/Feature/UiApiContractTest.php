<?php

namespace Tests\Feature;

use App\Contracts\GeminiClientInterface;
use App\Enums\UserRole;
use App\Models\SignInEvent;
use App\Models\User;
use App\Services\AiPromptService;
use App\Services\RuntimeSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Sends the requests recorded in tests/contracts/ui-api.json, which the Vitest page tests also use,
 * so the React pages and the API cannot drift apart unnoticed.
 */
class UiApiContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_accepts_ui_requests_and_returns_the_fields_the_ui_reads(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->enableFeatures($admin);

        DB::table('sessions')->insert([
            'id' => Str::random(40),
            'user_id' => $user->id,
            'ip_address' => '203.0.113.7',
            'user_agent' => 'Firefox/1',
            'payload' => '',
            'last_activity' => time(),
        ]);
        SignInEvent::query()->create([
            'user_id' => $user->id,
            'method' => 'password',
            'status' => 'succeeded',
            'ip_address' => '203.0.113.9',
            'occurred_at' => now(),
        ]);

        /** @var array<string, array{method: string, path: string, request: array<string, mixed>|null, status: int, response: array<mixed>|null}> $contracts */
        $contracts = json_decode((string) file_get_contents(base_path('tests/contracts/ui-api.json')), true, flags: JSON_THROW_ON_ERROR);

        // Deletion signs the user out, so it has to run last.
        $deletion = $contracts['account_deletion'];
        unset($contracts['account_deletion']);
        $contracts['account_deletion'] = $deletion;

        foreach ($contracts as $name => $contract) {
            $request = $contract['request'] ?? [];
            if (($request['expires_at'] ?? null) === '<iso-date>') {
                $request['expires_at'] = now()->addDays(30)->toIso8601ZuluString('millisecond');
            }

            $response = $this->actingAs($user)
                ->withSession(['sudo_at' => now()->toIso8601String()])
                ->withHeader('Referer', (string) config('app.url'))
                ->json($contract['method'], $contract['path'], $request);

            $this->assertSame($contract['status'], $response->status(), "{$name}: ".$response->getContent());

            if ($contract['response'] === null) {
                continue;
            }

            $isList = array_is_list($contract['response']);
            $expected = $isList ? $contract['response'][0] : $contract['response'];
            $actual = $isList ? $response->json('data.0') : $response->json('data');
            $this->assertIsArray($actual, $name);
            $this->assertSame([], array_diff(array_keys($expected), array_keys($actual)), "{$name} is missing fields the UI reads.");
        }
    }

    private function enableFeatures(User $admin): void
    {
        $settings = app(RuntimeSettingsService::class);
        $settings->set('gemini_api_key', 'test-key', $admin, 'Test', sudoConfirmed: true);
        $settings->set('flag_ai_enabled', true, $admin, 'Test', sudoConfirmed: true);
        $settings->set('flag_referrals_enabled', true, $admin, 'Test', sudoConfirmed: true);

        $prompts = app(AiPromptService::class);
        $prompts->publish($prompts->createDraft(
            prompt: $prompts->upsertPrompt('support.triage', 'Triage'),
            systemPrompt: 'Classify.',
            responseSchema: ['type' => 'object', 'properties' => ['category' => ['type' => 'string']], 'required' => ['category']],
        ), $admin);

        $this->mock(GeminiClientInterface::class)->shouldReceive('generateStructured')
            ->andReturn(['raw_text' => '{"category":"billing"}', 'input_tokens' => 1, 'output_tokens' => 1]);
    }
}
