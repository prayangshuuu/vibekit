<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email_normalized', 320)->nullable()->after('email');
            $table->string('role', 32)->default('user')->after('password');
            $table->string('status', 32)->default('active')->after('role');
            $table->timestampTz('suspended_until')->nullable()->after('status');
            $table->timestampTz('reset_required_at')->nullable()->after('suspended_until');
            $table->unsignedBigInteger('auth_revision')->default(0)->after('reset_required_at');
            $table->timestampTz('deleted_at')->nullable()->after('remember_token');
        });

        DB::table('users')->orderBy('id')->each(function (object $user): void {
            DB::table('users')
                ->where('id', $user->id)
                ->update([
                    'email_normalized' => mb_strtolower(trim((string) $user->email), 'UTF-8'),
                ]);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('email_normalized', 320)->nullable(false)->unique()->change();
            $table->index(['role', 'status', 'id']);
            $table->index(['created_at', 'id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('user', 'admin'))");
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('active', 'suspended', 'banned', 'deletion_pending'))");
        }

        Schema::table('sessions', function (Blueprint $table): void {
            $table->string('opaque_id', 64)->nullable()->unique()->after('id');
            $table->string('auth_method', 32)->nullable()->after('user_agent');
            $table->unsignedBigInteger('auth_revision')->nullable()->after('auth_method');
            $table->timestampTz('authenticated_at')->nullable()->after('auth_revision');
            $table->timestampTz('sudo_at')->nullable()->after('authenticated_at');
            $table->index(['user_id', 'last_activity']);
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_status_check');
        }

        Schema::table('sessions', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'last_activity']);
            $table->dropUnique(['opaque_id']);
            $table->dropColumn([
                'opaque_id',
                'auth_method',
                'auth_revision',
                'authenticated_at',
                'sudo_at',
            ]);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['role', 'status', 'id']);
            $table->dropIndex(['created_at', 'id']);
            $table->dropUnique(['email_normalized']);
            $table->dropColumn([
                'email_normalized',
                'role',
                'status',
                'suspended_until',
                'reset_required_at',
                'auth_revision',
                'deleted_at',
            ]);
        });
    }
};
