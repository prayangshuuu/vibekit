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
                DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_email_unique');
                DB::statement('ALTER TABLE notification_preferences DROP CONSTRAINT IF EXISTS notification_preferences_user_id_type_unique');
            }
            DB::statement('DROP INDEX IF EXISTS users_email_unique');
            DB::statement('CREATE UNIQUE INDEX users_email_unique ON users (email) WHERE deleted_at IS NULL');

            DB::statement('DROP INDEX IF EXISTS notification_preferences_user_id_type_unique');
            DB::statement('CREATE UNIQUE INDEX notification_preferences_user_global_unique ON notification_preferences (user_id) WHERE type IS NULL');
            DB::statement('CREATE UNIQUE INDEX notification_preferences_user_type_unique ON notification_preferences (user_id, type) WHERE type IS NOT NULL');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS users_email_unique');
            Schema::table('users', function (Blueprint $table): void {
                $table->unique('email');
            });

            DB::statement('DROP INDEX IF EXISTS notification_preferences_user_global_unique');
            DB::statement('DROP INDEX IF EXISTS notification_preferences_user_type_unique');
            Schema::table('notification_preferences', function (Blueprint $table): void {
                $table->unique(['user_id', 'type']);
            });
        }
    }
};
