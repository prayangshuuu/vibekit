<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auth_challenges', function (Blueprint $table): void {
            $table->id();
            $table->string('purpose', 32);
            $table->uuid('challenge')->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('session_fingerprint', 64);
            $table->text('new_email_ciphertext')->nullable();
            $table->string('verifier', 128)->nullable();
            $table->json('public_challenge')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('expires_at');
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'purpose', 'expires_at']);
            $table->index(['expires_at']);
        });

        Schema::create('sign_in_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->timestampTz('occurred_at');
            $table->ipAddress('ip_address')->nullable();
            $table->string('device', 64)->nullable();
            $table->string('browser', 64)->nullable();
            $table->string('method', 32);
            $table->string('status', 32);
            $table->string('reason_code', 64)->nullable();
            $table->string('request_id', 64)->nullable();

            $table->index(['user_id', 'occurred_at', 'id']);
            $table->index(['occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_in_events');
        Schema::dropIfExists('auth_challenges');
    }
};
