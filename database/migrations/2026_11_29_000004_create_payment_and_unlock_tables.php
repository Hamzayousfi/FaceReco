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
        /*
         * Payments outlive the accounts involved (accounting / legal retention),
         * so user references are nulled rather than cascaded on deletion.
         */
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('purpose', 40)->default('profile_unlock');
            $table->string('provider', 40);
            $table->string('provider_reference')->nullable();
            $table->string('provider_payment_reference')->nullable();
            $table->text('checkout_url')->nullable();
            $table->string('idempotency_key', 64)->unique();
            $table->unsignedInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('status', 20)->default('pending');
            $table->string('failure_reason', 255)->nullable();
            $table->string('refund_reference')->nullable();
            $table->string('refund_reason', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_reference']);
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'target_user_id', 'status']);
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('provider', 40);
            $table->string('event_id');
            $table->string('event_type', 120);
            $table->foreignUuid('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('outcome', 40)->default('received');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'event_id']);
        });

        Schema::create('profile_unlocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('target_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('status', 20)->default('active');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'target_user_id']);
            $table->index(['target_user_id', 'status']);
        });

        DB::statement('ALTER TABLE profile_unlocks ADD CONSTRAINT profile_unlocks_no_self_unlock CHECK (user_id <> target_user_id)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('profile_unlocks');
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payments');
    }
};
