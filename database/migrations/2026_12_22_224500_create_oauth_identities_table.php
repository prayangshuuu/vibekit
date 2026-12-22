<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_identities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('provider_key', 32);
            $table->string('provider_subject', 255);
            $table->timestampTz('linked_at');
            $table->timestampsTz();

            $table->unique(['provider_key', 'provider_subject']);
            $table->unique(['user_id', 'provider_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_identities');
    }
};
