<?php

namespace Tests\Feature;

use App\Contracts\GeminiClientInterface;
use App\Contracts\MalwareScanner;
use App\Enums\UserRole;
use App\Jobs\DeliverWebhookJob;
use App\Models\AiConversationMessage;
use App\Models\AiRun;
use App\Models\AiTokenBudget;
use App\Models\Upload;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookDeliveryAttempt;
use App\Models\WebhookEndpoint;
use App\Services\AiPromptService;
use App\Services\AiRunService;
use App\Services\GeminiHttpClient;
use App\Services\RuntimeSettingsService;
use App\Services\UploadService;
use App\Services\WebhookService;
use App\Support\Ai\TransientProviderException;
use App\Support\Net\HostResolver;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class FailureRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_stale_ai_run_is_failed_once_and_releases_its_reservation(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $user = User::factory()->create();
        $settings = app(RuntimeSettingsService::class);
        $settings->set('gemini_api_key', 'test-key', $admin, 'Test', sudoConfirmed: true);
        $settings->set('flag_ai_enabled', true, $admin, 'Test', sudoConfirmed: true);
        $prompts = app(AiPromptService::class);
        $prompts->publish($prompts->createDraft(
            prompt: $prompts->upsertPrompt('support.triage', 'Triage'),
            systemPrompt: 'Classify.',
            responseSchema: ['type' => 'object', 'properties' => ['a' => ['type' => 'string']], 'required' => ['a']],
        ), $admin);

        $aiRuns = app(AiRunService::class);
        $run = $aiRuns->submit($user, 'support.triage', 'hello');
        $run->forceFill(['status' => 'running'])->save();
        $reserved = fn (): int => (int) AiTokenBudget::query()->where('scope', 'user:'.$user->id)->value('tokens_reserved');

        $this->assertSame(0, $aiRuns->failStale(), 'A run inside its deadline must be left alone.');
        $this->assertGreaterThan(0, $reserved());

        $this->travel(4)->minutes();
        $this->assertSame(1, $aiRuns->failStale());
        $this->assertSame(0, $aiRuns->failStale());

        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame('deadline_exceeded', $run->fresh()->error_code);
        $this->assertSame(0, $reserved());
    }

    public function test_finished_ai_run_stays_successful_when_saving_history_fails(): void
    {
        [$user, $aiRuns] = $this->aiReady();
        AiConversationMessage::creating(fn () => throw new RuntimeException('History storage is down'));

        $run = $aiRuns->submit($user, 'support.triage', 'hello', 'conv-1')->refresh();

        $this->assertSame('succeeded', $run->status);
        $this->assertSame(['a' => 'ok'], $run->result);
        $budget = AiTokenBudget::query()->where('scope', 'user:'.$user->id)->firstOrFail();
        $this->assertSame(0, (int) $budget->tokens_reserved);
        $this->assertSame(15, (int) $budget->tokens_used, 'Tokens must be charged once.');
    }

    public function test_simultaneous_ai_requests_with_one_idempotency_key_share_a_run(): void
    {
        [$user, $aiRuns] = $this->aiReady();
        $rival = null;

        // Another request saves the same key after this one has checked for it.
        AiRun::creating(function (AiRun $run) use (&$rival): void {
            if ($rival === null) {
                $rival = [...$run->getAttributes(), 'input_text' => 'rival', 'created_at' => now(), 'updated_at' => now()];
                DB::table('ai_runs')->insert($rival);
            }
        });
        // That request committed on its own connection, so this one's rollback does not undo it.
        Event::listen(TransactionRolledBack::class, function () use (&$rival): void {
            DB::table('ai_runs')->insertOrIgnore($rival);
        });

        $run = $aiRuns->submit($user, 'support.triage', 'hello', null, 'key-1');

        $this->assertSame('rival', $run->input_text);
        $this->assertSame(1, AiRun::query()->count());
        $this->assertSame(0, (int) AiTokenBudget::query()->where('scope', 'user:'.$user->id)->sum('tokens_reserved'));
    }

    /**
     * @return array{User, AiRunService}
     */
    private function aiReady(): array
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $settings = app(RuntimeSettingsService::class);
        $settings->set('gemini_api_key', 'test-key', $admin, 'Test', sudoConfirmed: true);
        $settings->set('flag_ai_enabled', true, $admin, 'Test', sudoConfirmed: true);
        $prompts = app(AiPromptService::class);
        $prompts->publish($prompts->createDraft(
            prompt: $prompts->upsertPrompt('support.triage', 'Triage'),
            systemPrompt: 'Classify.',
            responseSchema: ['type' => 'object', 'properties' => ['a' => ['type' => 'string']], 'required' => ['a']],
        ), $admin);
        $this->mock(GeminiClientInterface::class)
            ->shouldReceive('generateStructured')
            ->andReturn(['raw_text' => '{"a":"ok"}', 'input_tokens' => 10, 'output_tokens' => 5]);

        return [User::factory()->create(), app(AiRunService::class)];
    }

    public function test_abandoned_and_lost_webhook_deliveries_are_recovered(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $endpoint = $this->endpoint($user);
        $abandoned = $this->delivery($endpoint, ['status' => 'delivering', 'leased_until' => now()->subMinutes(2)]);
        $exhausted = $this->delivery($endpoint, ['status' => 'delivering', 'leased_until' => now()->subMinutes(2), 'attempt_count' => 4]);
        $active = $this->delivery($endpoint, ['status' => 'delivering', 'leased_until' => now()->addSeconds(20)]);
        $lost = $this->delivery($endpoint, ['status' => 'pending', 'next_attempt_at' => now()->subMinutes(10)]);

        $this->assertSame(3, app(WebhookService::class)->recoverStale());
        $this->assertSame(0, app(WebhookService::class)->recoverStale());

        $this->assertSame('pending', $abandoned->fresh()->status);
        $this->assertSame(1, $abandoned->fresh()->attempt_count);
        $this->assertSame('failed', $exhausted->fresh()->status);
        $this->assertSame('delivering', $active->fresh()->status);
        Queue::assertPushed(DeliverWebhookJob::class, 2);
        Queue::assertPushed(DeliverWebhookJob::class, fn (DeliverWebhookJob $job): bool => $job->deliveryId === $lost->id);
    }

    public function test_webhook_retries_back_off_within_a_day(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response('', 503)]);
        $this->freezeSecond();
        $delivery = $this->delivery($this->endpoint(User::factory()->create()), ['status' => 'pending']);

        $total = 0;
        foreach ([60, 600, 3_600, 21_600] as $expected) {
            app(WebhookService::class)->deliver($delivery);
            $wait = (int) now()->diffInSeconds($delivery->refresh()->next_attempt_at);
            $this->assertGreaterThanOrEqual($expected * 0.8, $wait);
            $this->assertLessThanOrEqual(min($expected * 1.2, 21_600), $wait);
            $total += $wait;
        }
        $this->assertLessThan(86_400, $total);

        app(WebhookService::class)->deliver($delivery);
        $this->assertSame('failed', $delivery->refresh()->status);
        Queue::assertPushed(DeliverWebhookJob::class, 4);
    }

    public function test_webhook_honours_a_bounded_retry_after(): void
    {
        Queue::fake();
        $this->freezeSecond();
        $endpoint = $this->endpoint(User::factory()->create());

        foreach ([
            '900' => 900,
            '999999' => 21_600,
            now()->addSeconds(1_200)->toRfc7231String() => 1_200,
        ] as $header => $expected) {
            Http::swap(new HttpFactory);
            Http::fake(['*' => Http::response('', 429, ['Retry-After' => (string) $header])]);
            $delivery = $this->delivery($endpoint, ['status' => 'pending']);
            app(WebhookService::class)->deliver($delivery);
            $this->assertSame($expected, (int) now()->diffInSeconds($delivery->refresh()->next_attempt_at));
        }
    }

    public function test_webhook_is_not_repeated_when_the_receiver_rejects_it(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response('', 410)]);
        $delivery = $this->delivery($this->endpoint(User::factory()->create()), ['status' => 'pending']);

        app(WebhookService::class)->deliver($delivery);

        $this->assertSame('failed', $delivery->refresh()->status);
        $this->assertSame(1, $delivery->attempt_count);
        Queue::assertNothingPushed();
    }

    public function test_ai_run_is_retried_after_a_temporary_provider_problem(): void
    {
        config(['queue.default' => 'database']);
        [$user, $aiRuns] = $this->aiReady();
        $this->mock(GeminiClientInterface::class)
            ->shouldReceive('generateStructured')->twice()
            ->andReturnUsing(
                fn () => throw new TransientProviderException('HTTP 503'),
                fn (): array => ['raw_text' => '{"a":"ok"}', 'input_tokens' => 10, 'output_tokens' => 5],
            );
        $reserved = fn (): int => (int) AiTokenBudget::query()->where('scope', 'user:'.$user->id)->value('tokens_reserved');

        $run = app(AiRunService::class)->submit($user, 'support.triage', 'hello');
        $held = $reserved();

        $this->artisan('queue:work', ['--once' => true]);
        $this->assertSame('queued', $run->refresh()->status);
        $this->assertSame($held, $reserved(), 'The reservation is kept for the next attempt.');

        $this->travel(6)->seconds();
        $this->artisan('queue:work', ['--once' => true]);
        $this->assertSame('succeeded', $run->refresh()->status);
        $this->assertSame(0, $reserved());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_ai_run_fails_when_the_provider_stays_down_or_rejects_the_request(): void
    {
        config(['queue.default' => 'database']);
        [$user] = $this->aiReady();
        $failure = new TransientProviderException('HTTP 503');
        $gemini = $this->mock(GeminiClientInterface::class);
        $gemini->shouldReceive('generateStructured')->times(4)->andReturnUsing(function () use (&$failure): never {
            throw $failure;
        });

        $run = app(AiRunService::class)->submit($user, 'support.triage', 'hello');
        foreach (range(1, 3) as $attempt) {
            $this->artisan('queue:work', ['--once' => true]);
            $this->travel(16)->seconds();
        }
        $this->assertSame('provider_error', $run->refresh()->error_code);

        $failure = new RuntimeException('HTTP 400');
        $rejected = app(AiRunService::class)->submit($user, 'support.triage', 'other');
        $this->artisan('queue:work', ['--once' => true]);
        $this->assertSame('provider_error', $rejected->refresh()->error_code);
        $this->assertSame(0, (int) AiTokenBudget::query()->where('scope', 'user:'.$user->id)->value('tokens_reserved'));
    }

    public function test_gemini_errors_are_classified(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin->value]);
        app(RuntimeSettingsService::class)->set('gemini_api_key', 'test-key', $admin, 'Test', sudoConfirmed: true);

        foreach ([429 => true, 503 => true, 400 => false, 403 => false] as $status => $transient) {
            Http::swap(new HttpFactory);
            Http::fake(['*' => Http::response([], $status)]);
            try {
                app(GeminiHttpClient::class)->embedText('model', 'text');
                $this->fail('An error response must throw.');
            } catch (RuntimeException $e) {
                $this->assertSame($transient, $e instanceof TransientProviderException, "HTTP {$status}");
            }
        }
    }

    public function test_webhook_connects_only_to_the_address_that_was_validated(): void
    {
        $user = User::factory()->create();
        $endpoint = $this->endpoint($user);
        $delivery = $this->delivery($endpoint, ['status' => 'pending']);

        // A rebinding DNS server answers with a public address first and a private one afterwards.
        $this->mock(HostResolver::class)->shouldReceive('resolve')->once()->andReturn(['93.184.216.34'], ['127.0.0.1']);
        $curl = null;
        Http::fake(function ($request, array $options) use (&$curl) {
            $curl = $options['curl'] ?? null;

            return Http::response('ok');
        });

        app(WebhookService::class)->deliver($delivery);

        $this->assertSame('succeeded', $delivery->fresh()->status);
        $this->assertSame([CURLOPT_RESOLVE => ['hooks.example.com:443:93.184.216.34']], $curl);
    }

    public function test_webhook_to_private_address_is_never_sent(): void
    {
        Queue::fake();
        Http::fake();
        $delivery = $this->delivery($this->endpoint(User::factory()->create()), ['status' => 'pending']);
        $this->mock(HostResolver::class)->shouldReceive('resolve')->andReturn(['169.254.169.254']);

        app(WebhookService::class)->deliver($delivery);

        Http::assertNothingSent();
        $this->assertSame('destination_rejected', WebhookDeliveryAttempt::query()->sole()->error_message);
    }

    public function test_unsafe_webhook_urls_are_rejected(): void
    {
        foreach ([
            'https://user:pass@example.com/hook',
            'https://example.com/hook#fragment',
            'https://localhost./hook',
            'https://[::ffff:10.0.0.1]/hook',
            'https://[64:ff9b::a00:1]/hook',
            'https://[::1]/hook',
            'https://100.64.0.1/hook',
            'https://169.254.169.254/latest',
        ] as $url) {
            try {
                app(WebhookService::class)->validateDestinationUrl($url);
                $this->fail("{$url} should have been rejected.");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_rotated_secret_and_remote_response_body_are_not_retained(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response('remote internal details', 500)]);
        $user = User::factory()->create();
        $endpoint = $this->endpoint($user);

        app(WebhookService::class)->rotateSecret($user, $endpoint);
        $this->assertNull($endpoint->fresh()->previous_secret_ciphertext);

        app(WebhookService::class)->deliver($this->delivery($endpoint, ['status' => 'pending']));
        $this->assertSame('HTTP 500', WebhookDeliveryAttempt::query()->sole()->error_message);
    }

    public function test_malware_is_quarantined_and_scanner_outage_keeps_upload_pending(): void
    {
        Storage::fake('local');
        config(['vibekit.malware_scan.driver' => 'clamav']);
        $user = User::factory()->create();
        $uploads = app(UploadService::class);

        $scanner = $this->mock(MalwareScanner::class);
        $scanner->shouldReceive('isClean')->times(3)->andReturnUsing(
            fn (): bool => true,
            fn (): bool => false,
            fn (): bool => throw new RuntimeException('unreachable'),
        );

        $this->assertSame('ready', $uploads->scanPendingUpload($this->upload($user))->status);
        $this->assertSame('quarantined', $uploads->scanPendingUpload($this->upload($user))->status);

        $pending = $this->upload($user);
        try {
            $uploads->scanPendingUpload($pending);
            $this->fail('A scanner outage must surface so the job is retried.');
        } catch (RuntimeException) {
            $this->assertSame('pending', $pending->fresh()->status);
        }
    }

    private function endpoint(User $user): WebhookEndpoint
    {
        return app(WebhookService::class)->createEndpoint($user, 'https://hooks.example.com/hook', ['ticket.created'])['endpoint'];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function delivery(WebhookEndpoint $endpoint, array $attributes): WebhookDelivery
    {
        return WebhookDelivery::query()->create([
            'delivery_uuid' => (string) Str::uuid(),
            'endpoint_id' => $endpoint->id,
            'user_id' => $endpoint->user_id,
            'event' => 'ticket.created',
            'payload' => ['test' => true],
            'attempt_count' => 0,
            ...$attributes,
        ]);
    }

    private function upload(User $user): Upload
    {
        $key = 'uploads/test/'.Str::ulid();
        Storage::disk('local')->put($key, 'plain text');

        return Upload::query()->create([
            'owner_id' => $user->id,
            'purpose' => 'ticket',
            'disk' => 'local',
            'object_key' => $key,
            'file_name' => 'note.txt',
            'detected_mime' => 'text/plain',
            'byte_size' => 10,
            'sha256' => hash('sha256', 'plain text'),
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);
    }
}
