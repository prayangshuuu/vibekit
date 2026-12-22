<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_ref', 64)->nullable();
            $table->string('subject_type', 64)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->string('action', 128);
            $table->string('outcome', 32);
            $table->string('reason', 1000)->nullable();
            $table->timestampTz('occurred_at');
            $table->string('request_id', 64)->nullable();
            $table->json('metadata');

            $table->index(['actor_id', 'occurred_at', 'id']);
            $table->index(['subject_type', 'subject_id', 'occurred_at', 'id']);
            $table->index(['action', 'occurred_at', 'id']);
        });

        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 120);
            $table->json('entitlements');
            $table->boolean('enabled')->default(true);
            $table->timestampsTz();
        });

        Schema::create('user_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->timestampTz('assigned_at');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_plans');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('audit_events');
    }
};
