<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 200);
            $table->string('status', 32)->default('open');
            $table->string('priority', 32)->default('normal');
            $table->timestamp('last_reply_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'id']);
            $table->index(['status', 'priority', 'id']);
            $table->index(['assigned_admin_id', 'status']);
        });

        Schema::create('support_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestamps();

            $table->index(['ticket_id', 'is_internal', 'id']);
        });

        Schema::create('support_message_uploads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('support_messages')->cascadeOnDelete();
            $table->foreignId('upload_id')->constrained('uploads')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['message_id', 'upload_id']);
        });

        Schema::create('domain_events', function (Blueprint $table): void {
            $table->id();
            $table->string('event_type', 64);
            $table->string('aggregate_type', 64);
            $table->string('aggregate_id', 64);
            $table->jsonb('payload');
            $table->timestamp('occurred_at');

            $table->index(['event_type', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_events');
        Schema::dropIfExists('support_message_uploads');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
    }
};
