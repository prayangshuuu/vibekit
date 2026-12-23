<?php

namespace App\Services;

use App\Models\AiRun;
use App\Models\SignInEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

class OperationsMonitor
{
    private const HEARTBEAT = 'ops:worker_heartbeat';

    public function recordHeartbeat(): void
    {
        Cache::forever(self::HEARTBEAT, now()->getTimestamp());
    }

    /**
     * @return array<string, string> Problem descriptions, keyed by a stable name.
     */
    public function problems(): array
    {
        $hourAgo = now()->subHour();

        $counts = [
            'queue_size' => ['Jobs waiting in the queue', Queue::size()],
            'failed_jobs_per_hour' => ['Jobs failed in the last hour', $this->failedJobsSince($hourAgo->toDateTimeString())],
            'ai_errors_per_hour' => [
                'AI runs failed at the provider in the last hour',
                AiRun::query()->where('error_code', 'provider_error')->where('updated_at', '>=', $hourAgo)->count(),
            ],
            'failed_sign_ins_per_hour' => [
                'Failed sign-ins in the last hour',
                SignInEvent::query()->where('status', 'failed')->where('occurred_at', '>=', $hourAgo)->count(),
            ],
        ];

        $problems = [];
        $silentFor = $this->workerSilentMinutes();
        if ($silentFor >= (int) config('vibekit.ops.worker_silent_minutes')) {
            $problems['worker_silent'] = "No queue worker has finished a job for {$silentFor} minutes.";
        }

        foreach ($counts as $name => [$label, $count]) {
            $limit = (int) config("vibekit.ops.{$name}");
            if ($count >= $limit) {
                $problems[$name] = "{$label}: {$count} (alert limit {$limit}).";
            }
        }

        return $problems;
    }

    /**
     * Log each problem once per repeat window, so a long outage does not flood the channel.
     *
     * @param  array<string, string>  $problems
     */
    public function alert(array $problems): void
    {
        $channel = config('vibekit.ops.alert_channel');
        $window = now()->addMinutes((int) config('vibekit.ops.repeat_minutes'));

        foreach ($problems as $name => $message) {
            if (Cache::add("ops:alerted:{$name}", true, $window)) {
                Log::channel(is_string($channel) && $channel !== '' ? $channel : null)
                    ->critical($message, ['alert' => $name]);
            }
        }
    }

    private function workerSilentMinutes(): int
    {
        // The first check after an install starts the clock, so a worker that never ran is noticed too.
        Cache::add(self::HEARTBEAT, now()->getTimestamp());

        return intdiv(max(0, now()->getTimestamp() - (int) Cache::get(self::HEARTBEAT)), 60);
    }

    private function failedJobsSince(string $time): int
    {
        return DB::table((string) config('queue.failed.table', 'failed_jobs'))->where('failed_at', '>=', $time)->count();
    }
}
