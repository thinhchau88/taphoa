<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Order module: unified ONLINE/POS orders, snapshot items, FEFO allocations, status history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('channel', 20);
            $table->string('fulfilment_type', 20);
            $table->unsignedBigInteger('customer_id');
            $table->boolean('is_walk_in')->default(false);

            // Customer, group & price list snapshots
            $table->string('customer_name', 150);
            $table->string('customer_phone', 20)->nullable();
            $table->string('customer_email', 191)->nullable();
            $table->unsignedBigInteger('customer_group_id')->nullable();
            $table->string('customer_group_code', 30);
            $table->string('customer_group_name', 100);
            $table->unsignedBigInteger('price_list_id')->nullable();
            $table->string('price_list_code', 30);
            $table->string('price_list_name', 120);

            // Delivery address snapshots
            $table->string('delivery_recipient_name', 150)->nullable();
            $table->string('delivery_phone', 20)->nullable();
            $table->string('delivery_address', 500)->nullable();
            $table->string('delivery_ward', 120)->nullable();
            $table->string('delivery_district', 120)->nullable();
            $table->string('delivery_province', 120)->nullable();

            // Four independent status dimensions
            $table->string('status', 30);
            $table->string('payment_status', 30);
            $table->string('inventory_status', 30);
            $table->string('debt_status', 30);
            $table->string('payment_method_code', 30);

            // Money & cost totals
            $table->decimal('items_subtotal', 15, 2)->default(0);
            $table->decimal('items_discount_total', 15, 2)->default(0);
            $table->decimal('order_discount_amount', 15, 2)->default(0);
            $table->decimal('shipping_fee', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('refunded_amount', 15, 2)->default(0);
            $table->decimal('returned_amount', 15, 2)->default(0);
            $table->decimal('credit_amount', 15, 2)->default(0);
            $table->decimal('cost_total', 15, 2)->default(0);

            $table->text('note')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->string('idempotency_key', 64)->nullable();

            $table->dateTime('ordered_at');
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('shipped_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('payment_expires_at')->nullable();
            $table->date('revenue_date')->nullable();

            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->unsignedBigInteger('cancelled_by_admin_id')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_orders_code');
            $table->unique('idempotency_key', 'uq_orders_idempotency_key');
            $table->index(['channel', 'status', 'ordered_at'], 'idx_orders_channel_status_ordered_at');
            $table->index(['customer_id', 'ordered_at'], 'idx_orders_customer_id_ordered_at');
            $table->index(['payment_status', 'status'], 'idx_orders_payment_status_status');
            $table->index('revenue_date', 'idx_orders_revenue_date');

            $table->foreign('customer_id', 'fk_orders_customer_id')
                ->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('customer_group_id', 'fk_orders_customer_group_id')
                ->references('id')->on('customer_groups')->nullOnDelete();
            $table->foreign('price_list_id', 'fk_orders_price_list_id')
                ->references('id')->on('price_lists')->nullOnDelete();
            $table->foreign('created_by_admin_id', 'fk_orders_created_by_admin_id')
                ->references('id')->on('admins')->nullOnDelete();
            $table->foreign('cancelled_by_admin_id', 'fk_orders_cancelled_by_admin_id')
                ->references('id')->on('admins')->nullOnDelete();
        });

        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_orders_amounts CHECK (grand_total >= 0 AND paid_amount >= 0 AND refunded_amount >= 0 AND returned_amount >= 0 AND credit_amount >= 0)');

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('product_variant_unit_id');

            // Snapshots
            $table->string('sku', 80);
            $table->string('barcode', 80)->nullable();
            $table->string('product_name', 200);
            $table->string('variant_name', 200);
            $table->json('variant_attributes')->nullable();
            $table->string('unit_name', 60);
            $table->unsignedInteger('conversion_factor');
            $table->unsignedBigInteger('price_list_id')->nullable();

            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('order_discount_allocated', 15, 2)->default(0);
            $table->decimal('line_total', 15, 2);
            $table->decimal('net_amount', 15, 2);
            $table->decimal('unit_cost', 15, 4)->default(0);
            $table->decimal('cost_total', 15, 2)->default(0);

            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->index('order_id', 'idx_order_items_order_id');
            $table->index('product_variant_unit_id', 'idx_order_items_variant_unit_id');

            $table->foreign('order_id', 'fk_order_items_order_id')
                ->references('id')->on('orders')->cascadeOnDelete();
            $table->foreign('product_id', 'fk_order_items_product_id')
                ->references('id')->on('products')->restrictOnDelete();
            $table->foreign('product_variant_id', 'fk_order_items_product_variant_id')
                ->references('id')->on('product_variants')->restrictOnDelete();
            $table->foreign('product_variant_unit_id', 'fk_order_items_variant_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
        });

        Schema::create('order_item_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_item_id');
            $table->unsignedBigInteger('inventory_batch_id');
            $table->unsignedBigInteger('inventory_batch_balance_id');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('total_cost', 15, 2);
            $table->dateTime('created_at');

            $table->index('order_item_id', 'idx_order_item_allocations_order_item_id');

            $table->foreign('order_item_id', 'fk_order_item_allocations_order_item_id')
                ->references('id')->on('order_items')->cascadeOnDelete();
            $table->foreign('inventory_batch_id', 'fk_order_item_allocations_batch_id')
                ->references('id')->on('inventory_batches')->restrictOnDelete();
            $table->foreign('inventory_batch_balance_id', 'fk_order_item_allocations_balance_id')
                ->references('id')->on('inventory_batch_balances')->restrictOnDelete();
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('actor_type', 20);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 150)->nullable();
            $table->string('note', 500)->nullable();
            $table->dateTime('created_at');

            $table->index(['order_id', 'created_at'], 'idx_order_status_histories_order_id_created_at');

            $table->foreign('order_id', 'fk_order_status_histories_order_id')
                ->references('id')->on('orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_item_allocations');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
