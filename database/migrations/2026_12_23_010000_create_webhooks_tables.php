<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_endpoints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('url', 2048);
            $table->jsonb('subscribed_events');
            $table->text('signing_secret_ciphertext');
            $table->text('previous_secret_ciphertext')->nullable();
            $table->timestamp('previous_secret_expires_at')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'enabled', 'id']);
        });

        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->uuid('delivery_uuid')->unique();
            $table->foreignId('endpoint_id')->constrained('webhook_endpoints')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('domain_event_id')->nullable()->constrained('domain_events')->nullOnDelete();
            $table->string('event', 64);
            $table->jsonb('payload');
            $table->string('status', 24)->default('pending');
            $table->integer('attempt_count')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('leased_until')->nullable();
            $table->timestamps();

            $table->index(['endpoint_id', 'status', 'id']);
            $table->index(['status', 'next_attempt_at']);
        });

        Schema::create('webhook_delivery_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_id')->constrained('webhook_deliveries')->cascadeOnDelete();
            $table->integer('number');
            $table->string('status', 24);
            $table->integer('http_status')->nullable();
            $table->integer('duration_ms');
            $table->string('error_message', 500)->nullable();
            $table->timestamp('attempted_at');

            $table->index(['delivery_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_delivery_attempts');
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
    }
};
