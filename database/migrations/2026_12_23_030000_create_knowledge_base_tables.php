<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kb_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->string('visibility', 16)->default('global');
            $table->unsignedBigInteger('active_revision_id')->nullable();
            $table->timestamps();

            $table->index(['visibility', 'owner_id']);
        });

        Schema::create('kb_document_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('kb_documents')->cascadeOnDelete();
            $table->integer('revision_number');
            $table->foreignId('upload_id')->nullable()->constrained('uploads')->nullOnDelete();
            $table->string('content_hash', 64);
            $table->string('embedding_profile', 64);
            $table->string('status', 24)->default('pending');
            $table->integer('chunk_count')->default(0);
            $table->string('error_code', 64)->nullable();
            $table->timestamps();

            $table->unique(['document_id', 'revision_number']);
            $table->index(['document_id', 'status']);
        });

        Schema::create('kb_chunks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('kb_documents')->cascadeOnDelete();
            $table->foreignId('revision_id')->constrained('kb_document_revisions')->cascadeOnDelete();
            $table->integer('chunk_index');
            $table->text('content');
            $table->string('content_hash', 64);
            $table->integer('token_count');
            $table->string('embedding_profile', 64);
            $table->timestamps();

            $table->unique(['revision_id', 'chunk_index']);
            $table->index(['document_id', 'revision_id', 'embedding_profile']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE kb_chunks ADD COLUMN embedding vector(768)');
            DB::statement('CREATE INDEX kb_chunks_embedding_hnsw ON kb_chunks USING hnsw (embedding vector_cosine_ops)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kb_chunks');
        Schema::dropIfExists('kb_document_revisions');
        Schema::dropIfExists('kb_documents');
    }
};
