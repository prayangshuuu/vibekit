<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uploads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('purpose', 32);
            $table->string('disk', 32);
            $table->string('object_key', 255)->unique();
            $table->string('file_name', 255)->nullable();
            $table->string('detected_mime', 128);
            $table->unsignedBigInteger('byte_size');
            $table->string('sha256', 64);
            $table->string('status', 32)->default('pending');
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('scan_completed_at')->nullable();
            $table->timestampsTz();

            $table->index(['owner_id', 'purpose']);
            $table->index(['status', 'expires_at']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('avatar_upload_id')->nullable()->after('webauthn_user_handle')->constrained('uploads')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('avatar_upload_id');
        });

        Schema::dropIfExists('uploads');
    }
};
