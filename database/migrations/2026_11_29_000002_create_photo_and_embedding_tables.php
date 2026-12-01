<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');

        Schema::create('user_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('disk', 40);
            $table->string('path');
            $table->string('thumbnail_path');
            $table->string('mime_type', 40);
            $table->unsignedInteger('size_bytes');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->char('content_hash', 64);
            $table->boolean('is_primary')->default(false);
            $table->string('status', 20)->default('pending');
            $table->string('failure_code', 40)->nullable();
            $table->string('failure_message', 255)->nullable();
            $table->float('quality_score')->nullable();
            $table->unsignedSmallInteger('processing_attempts')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'content_hash']);
            $table->index(['user_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        DB::statement('CREATE UNIQUE INDEX user_photos_one_primary_per_user ON user_photos (user_id) WHERE is_primary');

        $dimensions = (int) config('facematch.embedding.dimensions');

        Schema::create('face_embeddings', function (Blueprint $table) use ($dimensions) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_photo_id')->unique()->constrained()->cascadeOnDelete();
            $table->vector('embedding', $dimensions);
            $table->string('model_version', 80);
            $table->float('quality_score')->nullable();
            $table->boolean('is_searchable')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'is_searchable']);
        });

        /*
         * HNSW keeps query latency flat as the table grows and, unlike IVFFlat,
         * does not need training data or re-clustering. Only embeddings that are
         * currently eligible for discovery are indexed.
         */
        DB::statement('CREATE INDEX face_embeddings_searchable_hnsw ON face_embeddings USING hnsw (embedding vector_cosine_ops) WHERE is_searchable');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('face_embeddings');
        Schema::dropIfExists('user_photos');
    }
};
