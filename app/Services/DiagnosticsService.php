<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class DiagnosticsService
{
    /**
     * Report bootstrap environment checks as strictly Configured or Missing (never exposing values).
     *
     * @return array<string, string>
     */
    public function bootstrapDiagnostics(): array
    {
        return [
            'app_key' => $this->nonEmpty(config('app.key')),
            'otp_verifier_key' => $this->nonEmpty(config('vibekit.otp_verifier_key')),
            'database' => $this->checkDatabase(),
            'pgvector' => $this->checkPgvector(),
            'redis' => $this->checkRedis(),
            'mail' => $this->nonEmpty(config('mail.default')),
            'filesystem' => $this->nonEmpty(config('filesystems.default')),
        ];
    }

    private function nonEmpty(mixed $value): string
    {
        return is_string($value) && trim($value) !== '' ? 'Configured' : 'Missing';
    }

    private function checkDatabase(): string
    {
        try {
            DB::connection()->getPdo();

            return 'Configured';
        } catch (Throwable) {
            return 'Missing';
        }
    }

    private function checkPgvector(): string
    {
        try {
            if (DB::getDriverName() === 'mariadb') {
                DB::selectOne("SELECT VEC_FromText('[1]') AS v");

                return 'Configured';
            }
            if (DB::getDriverName() !== 'pgsql') {
                return 'Missing';
            }
            $row = DB::selectOne("SELECT extname FROM pg_extension WHERE extname = 'vector'");

            return $row !== null ? 'Configured' : 'Missing';
        } catch (Throwable) {
            return 'Missing';
        }
    }

    private function checkRedis(): string
    {
        try {
            if (config('cache.default') !== 'redis' && config('session.driver') !== 'redis') {
                return $this->nonEmpty(config('database.redis.default.host'));
            }

            Redis::connection()->ping();

            return 'Configured';
        } catch (Throwable) {
            return 'Missing';
        }
    }
}
