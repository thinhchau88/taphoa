<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery log of every outgoing notification (email, Zalo ZNS). One row per notification,
 * recipient and channel. `dedupe_key` is unique so the same business event can never be
 * delivered twice to the same recipient on the same channel. Tokens and secrets are never stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('channel', 20);
            $table->string('provider', 40);
            $table->string('recipient_type', 20);
            $table->string('recipient', 190)->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('related_type', 40)->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            $table->string('subject', 255)->nullable();
            $table->json('payload')->nullable();
            $table->string('status', 30)->default('PENDING');
            $table->boolean('retryable')->default(true);
            $table->json('response')->nullable();
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('retry_count')->default(0);
            $table->string('dedupe_key', 190);
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('dedupe_key', 'uq_notification_logs_dedupe_key');
            $table->index(['status', 'created_at'], 'idx_notification_logs_status_created');
            $table->index(['order_id'], 'idx_notification_logs_order');
            $table->index(['type', 'channel'], 'idx_notification_logs_type_channel');

            $table->foreign('order_id', 'fk_notification_logs_order_id')
                ->references('id')->on('orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
