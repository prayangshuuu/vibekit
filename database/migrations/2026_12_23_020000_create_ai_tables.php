<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_prompts', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name', 160);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('ai_prompt_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('prompt_id')->constrained('ai_prompts')->cascadeOnDelete();
            $table->integer('version');
            $table->text('system_prompt');
            $table->jsonb('response_schema');
            $table->string('model', 64);
            $table->string('status', 24)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['prompt_id', 'version']);
            $table->index(['prompt_id', 'status', 'version']);
        });

        Schema::create('ai_token_budgets', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 64);
            $table->date('budget_date');
            $table->unsignedBigInteger('tokens_reserved')->default(0);
            $table->unsignedBigInteger('tokens_used')->default(0);
            $table->unsignedBigInteger('daily_limit');
            $table->timestamps();

            $table->unique(['scope', 'budget_date']);
        });

        Schema::create('ai_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('prompt_id')->constrained('ai_prompts')->cascadeOnDelete();
            $table->foreignId('prompt_version_id')->constrained('ai_prompt_versions')->cascadeOnDelete();
            $table->string('conversation_id', 64)->nullable();
            $table->string('idempotency_key', 128)->nullable();
            $table->text('input_text');
            $table->string('status', 24)->default('queued');
            $table->jsonb('result')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->string('model', 64);
            $table->integer('input_tokens')->default(0);
            $table->integer('output_tokens')->default(0);
            $table->integer('reserved_tokens')->default(0);
            $table->boolean('cache_hit')->default(false);
            $table->integer('latency_ms')->nullable();
            $table->timestamp('deadline_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['user_id', 'status', 'id']);
            $table->index(['user_id', 'conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_runs');
        Schema::dropIfExists('ai_token_budgets');
        Schema::dropIfExists('ai_prompt_versions');
        Schema::dropIfExists('ai_prompts');
    }
};
