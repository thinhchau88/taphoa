<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Payment module: methods, payment attempts, gateway transactions/callbacks, refunds. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->boolean('supports_online')->default(true);
            $table->boolean('supports_pos')->default(true);
            $table->boolean('is_gateway')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->json('config')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_payment_methods_code');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('customer_id');
            $table->string('reason_type', 30);
            $table->string('reason', 500)->nullable();
            $table->decimal('amount', 15, 2);
            $table->decimal('refunded_amount', 15, 2)->default(0);
            $table->string('status', 30);
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_refunds_code');
            $table->index(['order_id', 'status'], 'idx_refunds_order_id_status');

            $table->foreign('order_id', 'fk_refunds_order_id')
                ->references('id')->on('orders')->restrictOnDelete();
            $table->foreign('customer_id', 'fk_refunds_customer_id')
                ->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('created_by_admin_id', 'fk_refunds_created_by_admin_id')
                ->references('id')->on('admins')->nullOnDelete();
        });

        DB::statement('ALTER TABLE refunds ADD CONSTRAINT chk_refunds_amounts CHECK (amount > 0 AND refunded_amount >= 0 AND refunded_amount <= amount)');

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('refund_id')->nullable();
            $table->string('direction', 10);
            $table->string('purpose', 30);
            $table->string('payment_method_code', 30);
            $table->string('status', 30);
            $table->decimal('amount', 15, 2);
            $table->decimal('tendered_amount', 15, 2)->nullable();
            $table->decimal('change_amount', 15, 2)->nullable();
            $table->string('reference_no', 120)->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->string('note', 500)->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->date('business_date')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->unsignedBigInteger('recorded_by_admin_id')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_payments_code');
            $table->unique('idempotency_key', 'uq_payments_idempotency_key');
            $table->index(['order_id', 'status'], 'idx_payments_order_id_status');
            $table->index(['customer_id', 'purpose'], 'idx_payments_customer_id_purpose');
            $table->index('reference_no', 'idx_payments_reference_no');
            $table->index('business_date', 'idx_payments_business_date');

            $table->foreign('order_id', 'fk_payments_order_id')
                ->references('id')->on('orders')->restrictOnDelete();
            $table->foreign('customer_id', 'fk_payments_customer_id')
                ->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('refund_id', 'fk_payments_refund_id')
                ->references('id')->on('refunds')->restrictOnDelete();
            $table->foreign('recorded_by_admin_id', 'fk_payments_recorded_by_admin_id')
                ->references('id')->on('admins')->nullOnDelete();
        });

        DB::statement('ALTER TABLE payments ADD CONSTRAINT chk_payments_amount CHECK (amount > 0)');

        Schema::create('payment_gateway_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payment_id');
            $table->string('gateway', 30);
            $table->string('request_type', 20);
            $table->string('merchant_ref', 80);
            $table->string('gateway_trans_id', 120)->nullable();
            $table->decimal('amount', 15, 2);
            $table->string('status', 30);
            $table->text('pay_url')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('merchant_ref', 'uq_pgt_merchant_ref');
            $table->index(['payment_id', 'status'], 'idx_pgt_payment_id_status');
            $table->index('gateway_trans_id', 'idx_pgt_gateway_trans_id');

            $table->foreign('payment_id', 'fk_pgt_payment_id')
                ->references('id')->on('payments')->cascadeOnDelete();
        });

        Schema::create('payment_gateway_callbacks', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 30);
            $table->string('merchant_ref', 80)->nullable();
            $table->char('payload_hash', 64);
            $table->string('status', 30);
            $table->boolean('signature_valid')->default(false);
            $table->json('raw_payload');
            $table->string('error_message', 500)->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['gateway', 'payload_hash'], 'uq_pgc_gateway_payload_hash');
            $table->index('merchant_ref', 'idx_pgc_merchant_ref');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_callbacks');
        Schema::dropIfExists('payment_gateway_transactions');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payment_methods');
    }
};
