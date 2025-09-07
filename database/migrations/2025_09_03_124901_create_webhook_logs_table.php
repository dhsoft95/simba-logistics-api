<?php
// database/migrations/xxxx_xx_xx_create_webhook_logs_table.php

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
        Schema::create('webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->string('client_code')->index();
            $table->string('webhook_url');
            $table->json('payload');
            $table->integer('status_code');
            $table->text('response_body')->nullable();
            $table->integer('response_time_ms');
            $table->boolean('success')->index();
            $table->timestamp('attempted_at');
            $table->string('waybill_number')->nullable()->index();
            $table->string('event_type')->nullable();

            // Indexes for performance
            $table->index(['client_code', 'attempted_at']);
            $table->index(['success', 'attempted_at']);
        });

        // Also update users table for webhook fields
        Schema::table('users', function (Blueprint $table) {
            $table->json('webhook_events')->nullable()->after('webhook_url');
            $table->timestamp('webhook_last_test')->nullable()->after('webhook_events');
            $table->enum('webhook_status', ['active', 'failed', 'disabled'])->default('active')->after('webhook_last_test');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_logs');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['webhook_events', 'webhook_last_test', 'webhook_status']);
        });
    }
};
