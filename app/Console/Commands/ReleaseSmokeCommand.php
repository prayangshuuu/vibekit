<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ReleaseSmokeCommand extends Command
{
    protected $signature = 'release:smoke';

    protected $description = 'Verify database, pgvector, cache, and core runtime readiness for release';

    public function handle(): int
    {
        if (app()->isProduction() && (config('app.debug') || config('vibekit.demo_mode'))) {
            $this->error('APP_DEBUG and DEMO_MODE must be false in production.');

            return self::FAILURE;
        }

        DB::select('SELECT 1');

        if (DB::getDriverName() === 'pgsql') {
            $ext = DB::select("SELECT extname FROM pg_extension WHERE extname = 'vector'");
            if ($ext === []) {
                $this->error('pgvector extension is not enabled.');

                return self::FAILURE;
            }
        }

        $key = 'release_smoke:'.now()->timestamp;
        Cache::put($key, 'ok', 10);
        if (Cache::get($key) !== 'ok') {
            $this->error('Cache round-trip failed.');

            return self::FAILURE;
        }
        Cache::forget($key);

        $this->info('Release smoke checks passed (DB, pgvector, cache).');

        return self::SUCCESS;
    }
}
