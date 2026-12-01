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
        Schema::create('matching_results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('matched_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('matched_photo_id')->constrained('user_photos')->cascadeOnDelete();
            $table->float('distance');
            $table->string('level', 20);
            $table->string('model_version', 80);
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('computed_at');
            $table->timestamps();

            $table->unique(['user_id', 'matched_user_id']);
            $table->index(['user_id', 'distance']);
            $table->index('matched_user_id');
        });

        Schema::create('user_blocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['blocker_id', 'blocked_id']);
            $table->index('blocked_id');
        });

        DB::statement('ALTER TABLE user_blocks ADD CONSTRAINT user_blocks_no_self_block CHECK (blocker_id <> blocked_id)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_blocks');
        Schema::dropIfExists('matching_results');
    }
};
