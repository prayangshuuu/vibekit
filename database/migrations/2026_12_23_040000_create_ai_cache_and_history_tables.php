<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_response_caches', function (Blueprint $table): void {
            $table->id();
            $table->string('cache_key', 64)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('prompt_version_id')->constrained('ai_prompt_versions')->cascadeOnDelete();
            $table->string('corpus_epoch', 64);
            $table->jsonb('result');
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['user_id', 'expires_at']);
        });

        Schema::create('ai_conversation_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('prompt_key', 64);
            $table->string('conversation_id', 64);
            $table->string('role', 16);
            $table->text('content_ciphertext');
            $table->timestamps();

            $table->index(['user_id', 'prompt_key', 'conversation_id', 'id'], 'ai_conv_msgs_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_conversation_messages');
        Schema::dropIfExists('ai_response_caches');
    }
};
