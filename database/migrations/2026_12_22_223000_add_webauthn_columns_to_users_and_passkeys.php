<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('password')->nullable()->change();
            $table->string('webauthn_user_handle', 64)->nullable()->unique()->after('auth_revision');
        });

        Schema::table('passkeys', function (Blueprint $table): void {
            $table->text('public_key')->nullable()->after('credential');
            $table->unsignedBigInteger('sign_count')->default(0)->after('public_key');
            $table->json('transports')->nullable()->after('sign_count');
            $table->boolean('backup_eligible')->default(false)->after('transports');
            $table->boolean('backup_state')->default(false)->after('backup_eligible');
        });
    }

    public function down(): void
    {
        Schema::table('passkeys', function (Blueprint $table): void {
            $table->dropColumn([
                'public_key',
                'sign_count',
                'transports',
                'backup_eligible',
                'backup_state',
            ]);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['webauthn_user_handle']);
            $table->dropColumn('webauthn_user_handle');
        });
    }
};
