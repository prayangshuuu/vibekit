<?php

namespace Tests\Feature;

use App\Jobs\RecordWorkerHeartbeatJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;

class OperationsMonitorTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_healthy_system_raises_no_alert(): void
    {
        Log::shouldReceive('channel')->never();
        RecordWorkerHeartbeatJob::dispatch();

        $this->artisan('ops:check')->expectsOutput('No problems found.')->assertExitCode(0);
    }

    public function test_a_silent_worker_and_failed_jobs_alert_once_per_window(): void
    {
        config(['vibekit.ops.alert_channel' => 'slack', 'vibekit.ops.failed_jobs_per_hour' => 2]);
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->shouldReceive('critical')->twice()->with(Mockery::type('string'), Mockery::on(
            fn (array $context): bool => in_array($context['alert'], ['worker_silent', 'failed_jobs_per_hour'], true),
        ));
        Log::shouldReceive('channel')->twice()->with('slack')->andReturn($logger);

        // The first check starts the clock, even if no worker ever ran.
        $this->artisan('ops:check')->expectsOutput('No problems found.');
        $this->travel(11)->minutes();
        foreach (range(1, 2) as $i) {
            DB::table('failed_jobs')->insert([
                'uuid' => (string) Str::uuid(), 'connection' => 'redis', 'queue' => 'default',
                'payload' => '{}', 'exception' => 'x', 'failed_at' => now(),
            ]);
        }

        $this->artisan('ops:check')->expectsOutput('No queue worker has finished a job for 11 minutes.');
        $this->artisan('ops:check')->expectsOutput('Jobs failed in the last hour: 2 (alert limit 2).');
    }

    public function test_health_check_fails_when_the_cache_is_down(): void
    {
        $this->get('/up')->assertOk();

        config(['app.debug' => false]);
        Cache::partialMock()->shouldReceive('get')->with('health')->andThrow(new RuntimeException('Connection refused'));
        $this->get('/up')->assertStatus(500)->assertDontSee('Connection refused');
    }

    public function test_request_id_reaches_the_log_context(): void
    {
        $this->withHeader('X-Request-Id', 'trace-123')->get('/up')->assertHeader('X-Request-Id', 'trace-123');

        $this->assertSame('trace-123', Context::get('request_id'));
    }
}
