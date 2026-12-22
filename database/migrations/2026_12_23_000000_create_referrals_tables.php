<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->unsignedBigInteger('clicks_count')->default(0);
            $table->timestamps();
        });

        Schema::create('referral_invites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->string('email_normalized', 255);
            $table->string('email_masked', 255);
            $table->string('token_hash', 64)->unique();
            $table->string('status', 24)->default('pending');
            $table->timestamp('expires_at');
            $table->foreignId('accepted_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->index(['referrer_id', 'status', 'id']);
            $table->index(['email_normalized', 'status']);
        });

        Schema::create('referral_conversions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('invite_id')->nullable()->constrained('referral_invites')->nullOnDelete();
            $table->string('source', 24);
            $table->string('status', 24)->default('signed_up');
            $table->string('abuse_reason', 255)->nullable();
            $table->timestamp('qualified_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_reason', 500)->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();

            $table->index(['referrer_id', 'status', 'id']);
        });

        Schema::create('referral_reward_ledger', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversion_id')->unique()->constrained('referral_conversions')->cascadeOnDelete();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->integer('amount_cents');
            $table->string('currency', 8)->default('USD');
            $table->string('reason', 500);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_reward_ledger');
        Schema::dropIfExists('referral_conversions');
        Schema::dropIfExists('referral_invites');
        Schema::dropIfExists('referral_codes');
    }
};
