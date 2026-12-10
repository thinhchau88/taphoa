<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bank transfer history: statement lines and manually entered transfers awaiting trusted confirmation.
 * A line only becomes money (a SUCCEEDED payment) when a permissioned admin confirms it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('bank_reference', 100);
            $table->string('direction', 10)->default('IN');
            $table->decimal('amount', 15, 2);
            $table->dateTime('transferred_at');
            $table->string('content', 500)->nullable();
            $table->string('sender_name', 150)->nullable();
            $table->string('source', 20);
            $table->string('status', 20);
            $table->unsignedBigInteger('matched_order_id')->nullable();
            $table->string('matched_order_code', 30)->nullable();
            $table->string('match_note', 300)->nullable();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->decimal('excess_amount', 15, 2)->default(0);
            $table->string('reject_reason', 300)->nullable();
            $table->json('raw_row')->nullable();
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->unsignedBigInteger('reviewed_by_admin_id')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('bank_reference', 'uq_bank_transactions_bank_reference');
            $table->unique('payment_id', 'uq_bank_transactions_payment_id');
            $table->index(['status', 'transferred_at'], 'idx_bank_transactions_status_transferred_at');
            $table->index('matched_order_id', 'idx_bank_transactions_matched_order_id');

            $table->foreign('matched_order_id', 'fk_bank_transactions_order_id')
                ->references('id')->on('orders')->restrictOnDelete();
            $table->foreign('payment_id', 'fk_bank_transactions_payment_id')
                ->references('id')->on('payments')->restrictOnDelete();
            $table->foreign('created_by_admin_id', 'fk_bank_transactions_created_by')
                ->references('id')->on('admins')->nullOnDelete();
            $table->foreign('reviewed_by_admin_id', 'fk_bank_transactions_reviewed_by')
                ->references('id')->on('admins')->nullOnDelete();
        });

        DB::statement('ALTER TABLE bank_transactions ADD CONSTRAINT chk_bank_transactions_amount CHECK (amount > 0 AND excess_amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_transactions');
    }
};
