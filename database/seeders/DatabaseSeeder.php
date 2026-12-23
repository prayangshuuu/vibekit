<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database idempotently.
     */
    public function run(): void
    {
        Plan::query()->updateOrCreate(
            ['code' => Plan::DEFAULT_CODE],
            [
                'name' => 'Starter Plan',
                'entitlements' => [
                    'ai_daily_runs' => 0,
                    'webhooks_max_endpoints' => 2,
                    'api_tokens_max' => 5,
                ],
                'enabled' => true,
            ],
        );

        if (! app()->isProduction()) {
            User::query()->updateOrCreate(
                ['email' => 'test@example.com'],
                [
                    'name' => 'Test User',
                    'password' => Hash::make('password'),
                    'email_verified_at' => now(),
                ],
            );
        }
    }
}
