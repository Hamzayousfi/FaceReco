<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('user_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('display_name', 60);
            $table->string('username', 30)->unique();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 30)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('bio', 500)->nullable();
            $table->jsonb('interests')->default('[]');
            $table->jsonb('languages')->default('[]');
            $table->string('contact_method', 30)->nullable();
            $table->text('contact_value')->nullable();
            $table->boolean('accepts_messages')->default(true);
            $table->string('photo_visibility', 20)->default('unlocked');
            $table->jsonb('field_visibility')->default('{}');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index('country');
        });

        Schema::create('matching_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_discoverable')->default(true);
            $table->boolean('hide_viewed')->default(false);
            $table->unsignedSmallInteger('min_age')->nullable();
            $table->unsignedSmallInteger('max_age')->nullable();
            $table->jsonb('countries')->nullable();
            $table->timestamps();
        });

        Schema::create('user_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('policy_version', 40);
            $table->timestamp('granted_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('biometric_data_deleted_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'type', 'withdrawn_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_consents');
        Schema::dropIfExists('matching_preferences');
        Schema::dropIfExists('user_profiles');
    }
};
