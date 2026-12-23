<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            if ($driver === 'pgsql') {
                DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_email_normalized_unique');
            }
            DB::statement('DROP INDEX IF EXISTS users_email_normalized_unique');
            DB::statement('CREATE UNIQUE INDEX users_email_normalized_unique ON users (email_normalized) WHERE deleted_at IS NULL');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS users_email_normalized_unique');
            Schema::table('users', function (Blueprint $table): void {
                $table->unique('email_normalized');
            });
        }
    }
};
