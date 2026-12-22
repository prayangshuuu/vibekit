<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 128)->unique();
            $table->json('value_jsonb')->nullable();
            $table->text('value_ciphertext')->nullable();
            $table->string('key_version', 32)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE app_settings ADD CONSTRAINT app_settings_single_repr CHECK (value_jsonb IS NULL OR value_ciphertext IS NULL)');
        }

        Schema::create('settings_revisions', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestampsTz();
        });

        DB::table('settings_revisions')->insert([
            'id' => 1,
            'revision' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings_revisions');
        Schema::dropIfExists('app_settings');
    }
};
