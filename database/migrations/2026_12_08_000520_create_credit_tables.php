<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Credit module: customer credit accounts, immutable ledger, receivables, allocations. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_credit_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->decimal('balance', 15, 2)->default(0);
            $table->decimal('total_charged', 15, 2)->default(0);
            $table->decimal('total_paid', 15, 2)->default(0);
            $table->unsignedInteger('last_sequence_no')->default(0);
            $table->dateTime('last_transaction_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('customer_id', 'uq_cca_customer_id');

            $table->foreign('customer_id', 'fk_cca_customer_id')
                ->references('id')->on('customers')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE customer_credit_accounts ADD CONSTRAINT chk_cca_balance CHECK (balance >= 0)');

        Schema::create('customer_debts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('credit_account_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('source_type', 30);
            $table->decimal('original_amount', 15, 2);
            $table->decimal('settled_amount', 15, 2)->default(0);
            $table->decimal('outstanding_amount', 15, 2)->storedAs('original_amount - settled_amount');
            $table->string('status', 30);
            $table->dateTime('opened_at');
            $table->dateTime('settled_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('order_id', 'uq_customer_debts_order_id');
            $table->index(['credit_account_id', 'status', 'opened_at'], 'idx_customer_debts_account_status_opened');

            $table->foreign('credit_account_id', 'fk_customer_debts_account_id')
                ->references('id')->on('customer_credit_accounts')->restrictOnDelete();
            $table->foreign('customer_id', 'fk_customer_debts_customer_id')
                ->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('order_id', 'fk_customer_debts_order_id')
                ->references('id')->on('orders')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE customer_debts ADD CONSTRAINT chk_customer_debts_amounts CHECK (original_amount > 0 AND settled_amount >= 0 AND settled_amount <= original_amount)');

        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('credit_account_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedInteger('sequence_no');
            $table->string('type', 30);
            $table->decimal('amount', 15, 2);
            $table->decimal('balance_after', 15, 2);
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('reverses_transaction_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('actor_type', 20);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 150)->nullable();
            $table->dateTime('occurred_at');
            $table->dateTime('created_at');

            $table->unique(['credit_account_id', 'sequence_no'], 'uq_credit_tx_account_seq');
            $table->unique('reverses_transaction_id', 'uq_credit_tx_reverses_id');
            $table->index(['customer_id', 'occurred_at'], 'idx_credit_tx_customer_occurred');

            $table->foreign('credit_account_id', 'fk_credit_tx_account_id')
                ->references('id')->on('customer_credit_accounts')->restrictOnDelete();
            $table->foreign('customer_id', 'fk_credit_tx_customer_id')
                ->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('order_id', 'fk_credit_tx_order_id')
                ->references('id')->on('orders')->restrictOnDelete();
            $table->foreign('payment_id', 'fk_credit_tx_payment_id')
                ->references('id')->on('payments')->restrictOnDelete();
            $table->foreign('reverses_transaction_id', 'fk_credit_tx_reverses_id')
                ->references('id')->on('credit_transactions')->restrictOnDelete();
        });

        Schema::create('credit_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('credit_transaction_id');
            $table->unsignedBigInteger('customer_debt_id');
            $table->decimal('amount', 15, 2);
            $table->dateTime('created_at');

            $table->index('credit_transaction_id', 'idx_credit_allocations_tx_id');
            $table->index('customer_debt_id', 'idx_credit_allocations_debt_id');

            $table->foreign('credit_transaction_id', 'fk_credit_allocations_tx_id')
                ->references('id')->on('credit_transactions')->restrictOnDelete();
            $table->foreign('customer_debt_id', 'fk_credit_allocations_debt_id')
                ->references('id')->on('customer_debts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_allocations');
        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('customer_debts');
        Schema::dropIfExists('customer_credit_accounts');
    }
};
