<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Inventory module: batches, unit balances, stocks, immutable ledger, receipts, reservations, adjustments, cost history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('batch_code', 50);
            $table->string('source_type', 30);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->date('manufactured_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('status', 20)->default('ACTIVE');
            $table->string('block_reason', 255)->nullable();
            $table->dateTime('received_at');
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['warehouse_id', 'product_variant_id', 'batch_code'], 'uq_inventory_batches_wi_pvi_bc');
            $table->index(['product_variant_id', 'warehouse_id', 'status', 'expires_on', 'received_at'], 'idx_inventory_batches_pvi_wi_s_eo_ra');
            $table->index(['expires_on', 'status'], 'idx_inventory_batches_expires_on_status');

            $table->foreign('warehouse_id', 'fk_inventory_batches_warehouse_id')
                ->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('product_variant_id', 'fk_inventory_batches_product_variant_id')
                ->references('id')->on('product_variants')->restrictOnDelete();
            $table->foreign('supplier_id', 'fk_inventory_batches_supplier_id')
                ->references('id')->on('suppliers')->restrictOnDelete();
        });

        Schema::create('inventory_batch_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('inventory_batch_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('product_variant_unit_id');
            $table->unsignedInteger('conversion_factor');
            $table->unsignedInteger('on_hand_quantity')->default(0);
            $table->unsignedInteger('reserved_quantity')->default(0);
            $table->decimal('total_cost', 15, 2)->default(0);
            $table->unsignedBigInteger('basis_on_hand_quantity')->storedAs('on_hand_quantity * conversion_factor');
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['inventory_batch_id', 'product_variant_unit_id'], 'uq_inventory_batch_balances_ibi_pvui');
            $table->index(['product_variant_unit_id', 'warehouse_id', 'on_hand_quantity'], 'idx_inventory_batch_balances_pvui_wi_ohq');
            $table->index(['product_variant_id', 'warehouse_id'], 'idx_inventory_batch_balances_pvi_wi');

            $table->foreign('warehouse_id', 'fk_inventory_batch_balances_warehouse_id')
                ->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('inventory_batch_id', 'fk_inventory_batch_balances_inventory_batch_id')
                ->references('id')->on('inventory_batches')->restrictOnDelete();
            $table->foreign('product_variant_id', 'fk_inventory_batch_balances_product_variant_id')
                ->references('id')->on('product_variants')->restrictOnDelete();
            $table->foreign('product_variant_unit_id', 'fk_inventory_batch_balances_product_variant_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
            $table->foreign(['product_variant_unit_id', 'product_variant_id'], 'fk_inventory_batch_balances_pvui_pvi')
                ->references(['id', 'product_variant_id'])->on('product_variant_units')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE inventory_batch_balances ADD CONSTRAINT chk_inventory_batch_balances_1 CHECK (reserved_quantity <= on_hand_quantity)');
        DB::statement('ALTER TABLE inventory_batch_balances ADD CONSTRAINT chk_inventory_batch_balances_2 CHECK (total_cost >= 0)');
        DB::statement('ALTER TABLE inventory_batch_balances ADD CONSTRAINT chk_inventory_batch_balances_3 CHECK (on_hand_quantity > 0 OR total_cost = 0)');

        Schema::create('inventory_stocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('product_variant_unit_id');
            $table->unsignedInteger('on_hand_quantity')->default(0);
            $table->unsignedInteger('reserved_quantity')->default(0);
            $table->unsignedInteger('available_quantity')->storedAs('on_hand_quantity - reserved_quantity');
            $table->decimal('total_cost', 15, 2)->default(0);
            $table->decimal('last_unit_cost', 15, 4)->nullable();
            $table->decimal('average_unit_cost', 15, 4)->nullable();
            $table->dateTime('last_received_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['warehouse_id', 'product_variant_unit_id'], 'uq_inventory_stocks_wi_pvui');
            $table->index(['product_variant_id', 'warehouse_id'], 'idx_inventory_stocks_pvi_wi');
            $table->index('available_quantity', 'idx_inventory_stocks_available_quantity');

            $table->foreign('warehouse_id', 'fk_inventory_stocks_warehouse_id')
                ->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('product_variant_id', 'fk_inventory_stocks_product_variant_id')
                ->references('id')->on('product_variants')->restrictOnDelete();
            $table->foreign('product_variant_unit_id', 'fk_inventory_stocks_product_variant_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
            $table->foreign(['product_variant_unit_id', 'product_variant_id'], 'fk_inventory_stocks_pvui_pvi')
                ->references(['id', 'product_variant_id'])->on('product_variant_units')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE inventory_stocks ADD CONSTRAINT chk_inventory_stocks_1 CHECK (reserved_quantity <= on_hand_quantity)');

        Schema::create('inventory_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('inventory_batch_id');
            $table->unsignedBigInteger('inventory_batch_balance_id');
            $table->unsignedBigInteger('product_variant_unit_id');
            $table->unsignedInteger('conversion_factor');
            $table->string('type', 30);
            $table->integer('on_hand_change')->default(0);
            $table->integer('reserved_change')->default(0);
            $table->bigInteger('basis_quantity_change')->default(0);
            $table->decimal('cost_change', 15, 2)->default(0);
            $table->unsignedInteger('on_hand_after');
            $table->unsignedInteger('reserved_after');
            $table->decimal('total_cost_after', 15, 2);
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->string('actor_type', 20);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('reason', 255)->nullable();
            $table->dateTime('occurred_at');
            $table->dateTime('created_at');

            $table->index(['inventory_batch_balance_id', 'id'], 'idx_inventory_transactions_ibbi_id');
            $table->index(['inventory_batch_id', 'id'], 'idx_inventory_transactions_ibi_id');
            $table->index(['product_variant_id', 'occurred_at'], 'idx_inventory_transactions_pvi_oa');
            $table->index(['product_variant_unit_id', 'occurred_at'], 'idx_inventory_transactions_pvui_oa');
            $table->index(['source_type', 'source_id'], 'idx_inventory_transactions_st_si');
            $table->index(['type', 'occurred_at'], 'idx_inventory_transactions_type_oa');

            $table->foreign('warehouse_id', 'fk_inventory_transactions_warehouse_id')
                ->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('product_variant_id', 'fk_inventory_transactions_product_variant_id')
                ->references('id')->on('product_variants')->restrictOnDelete();
            $table->foreign('inventory_batch_id', 'fk_inventory_transactions_inventory_batch_id')
                ->references('id')->on('inventory_batches')->restrictOnDelete();
            $table->foreign('inventory_batch_balance_id', 'fk_inventory_transactions_inventory_batch_balance_id')
                ->references('id')->on('inventory_batch_balances')->restrictOnDelete();
            $table->foreign('product_variant_unit_id', 'fk_inventory_transactions_product_variant_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('type', 30)->default('PURCHASE');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('purchase_order_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->string('status', 20)->default('DRAFT');
            $table->dateTime('received_at')->nullable();
            $table->string('supplier_invoice_no', 50)->nullable();
            $table->decimal('subtotal_amount', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by_admin_id');
            $table->unsignedBigInteger('posted_by_admin_id')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_goods_receipts_code');
            $table->index(['supplier_id', 'received_at'], 'idx_goods_receipts_si_ra');
            $table->index(['status', 'received_at'], 'idx_goods_receipts_status_ra');

            $table->foreign('supplier_id', 'fk_goods_receipts_supplier_id')
                ->references('id')->on('suppliers')->restrictOnDelete();
            $table->foreign('purchase_order_id', 'fk_goods_receipts_purchase_order_id')
                ->references('id')->on('purchase_orders')->restrictOnDelete();
            $table->foreign('warehouse_id', 'fk_goods_receipts_warehouse_id')
                ->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('created_by_admin_id', 'fk_goods_receipts_created_by_admin_id')
                ->references('id')->on('admins')->restrictOnDelete();
            $table->foreign('posted_by_admin_id', 'fk_goods_receipts_posted_by_admin_id')
                ->references('id')->on('admins')->restrictOnDelete();
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('goods_receipt_id');
            $table->unsignedBigInteger('purchase_order_item_id')->nullable();
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('product_variant_unit_id');
            $table->string('unit_name', 50);
            $table->unsignedInteger('conversion_factor');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('basis_quantity');
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('line_total', 15, 2);
            $table->string('batch_code', 50)->nullable();
            $table->date('manufactured_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->unsignedBigInteger('inventory_batch_id')->nullable();
            $table->unsignedBigInteger('inventory_batch_balance_id')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->foreign('goods_receipt_id', 'fk_goods_receipt_items_goods_receipt_id')
                ->references('id')->on('goods_receipts')->restrictOnDelete();
            $table->foreign('purchase_order_item_id', 'fk_goods_receipt_items_purchase_order_item_id')
                ->references('id')->on('purchase_order_items')->restrictOnDelete();
            $table->foreign('product_variant_id', 'fk_goods_receipt_items_product_variant_id')
                ->references('id')->on('product_variants')->restrictOnDelete();
            $table->foreign('product_variant_unit_id', 'fk_goods_receipt_items_product_variant_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
            $table->foreign('inventory_batch_id', 'fk_goods_receipt_items_inventory_batch_id')
                ->references('id')->on('inventory_batches')->restrictOnDelete();
            $table->foreign('inventory_batch_balance_id', 'fk_goods_receipt_items_inventory_batch_balance_id')
                ->references('id')->on('inventory_batch_balances')->restrictOnDelete();
            $table->foreign(['product_variant_unit_id', 'product_variant_id'], 'fk_goods_receipt_items_pvui_pvi')
                ->references(['id', 'product_variant_id'])->on('product_variant_units')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE goods_receipt_items ADD CONSTRAINT chk_goods_receipt_items_1 CHECK (quantity > 0)');
        DB::statement('ALTER TABLE goods_receipt_items ADD CONSTRAINT chk_goods_receipt_items_2 CHECK (unit_cost >= 0)');

        Schema::create('inventory_reservations', function (Blueprint $table) {
            $table->id();
            $table->string('reference_type', 40);
            $table->unsignedBigInteger('reference_id');
            $table->unsignedBigInteger('reference_line_id')->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('product_variant_unit_id');
            $table->unsignedBigInteger('inventory_batch_id');
            $table->unsignedBigInteger('inventory_batch_balance_id');
            $table->unsignedInteger('quantity');
            $table->string('status', 20)->default('ACTIVE');
            $table->dateTime('consumed_at')->nullable();
            $table->dateTime('released_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('idempotency_key', 'uq_inventory_reservations_idempotency_key');
            $table->index(['reference_type', 'reference_id', 'status'], 'idx_inventory_reservations_ref_status');
            $table->index(['inventory_batch_balance_id', 'status'], 'idx_inventory_reservations_ibbi_status');

            $table->foreign('product_variant_id', 'fk_inventory_reservations_product_variant_id')
                ->references('id')->on('product_variants')->restrictOnDelete();
            $table->foreign('product_variant_unit_id', 'fk_inventory_reservations_product_variant_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
            $table->foreign('inventory_batch_id', 'fk_inventory_reservations_inventory_batch_id')
                ->references('id')->on('inventory_batches')->restrictOnDelete();
            $table->foreign('inventory_batch_balance_id', 'fk_inventory_reservations_inventory_batch_balance_id')
                ->references('id')->on('inventory_batch_balances')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE inventory_reservations ADD CONSTRAINT chk_inventory_reservations_1 CHECK (quantity > 0)');

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('warehouse_id');
            $table->string('type', 30);
            $table->string('status', 20)->default('DRAFT');
            $table->string('reason', 255);
            $table->text('note')->nullable();
            $table->decimal('total_cost_impact', 15, 2)->default(0);
            $table->unsignedBigInteger('created_by_admin_id');
            $table->unsignedBigInteger('posted_by_admin_id')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_stock_adjustments_code');
            $table->index(['status', 'created_at'], 'idx_stock_adjustments_status_ca');
            $table->index(['type', 'posted_at'], 'idx_stock_adjustments_type_pa');

            $table->foreign('warehouse_id', 'fk_stock_adjustments_warehouse_id')
                ->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('created_by_admin_id', 'fk_stock_adjustments_created_by_admin_id')
                ->references('id')->on('admins')->restrictOnDelete();
            $table->foreign('posted_by_admin_id', 'fk_stock_adjustments_posted_by_admin_id')
                ->references('id')->on('admins')->restrictOnDelete();
        });

        Schema::create('stock_adjustment_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stock_adjustment_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('product_variant_unit_id');
            $table->unsignedInteger('conversion_factor');
            $table->unsignedBigInteger('inventory_batch_id')->nullable();
            $table->unsignedBigInteger('inventory_batch_balance_id')->nullable();
            $table->unsignedInteger('quantity_before')->nullable();
            $table->integer('quantity_change');
            $table->unsignedInteger('quantity_after')->nullable();
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('cost_impact', 15, 2)->default(0);
            $table->string('new_batch_code', 50)->nullable();
            $table->date('new_expires_on')->nullable();
            $table->string('note', 255)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->foreign('stock_adjustment_id', 'fk_stock_adjustment_items_stock_adjustment_id')
                ->references('id')->on('stock_adjustments')->restrictOnDelete();
            $table->foreign('product_variant_id', 'fk_stock_adjustment_items_product_variant_id')
                ->references('id')->on('product_variants')->restrictOnDelete();
            $table->foreign('product_variant_unit_id', 'fk_stock_adjustment_items_product_variant_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
            $table->foreign('inventory_batch_id', 'fk_stock_adjustment_items_inventory_batch_id')
                ->references('id')->on('inventory_batches')->restrictOnDelete();
            $table->foreign('inventory_batch_balance_id', 'fk_stock_adjustment_items_inventory_batch_balance_id')
                ->references('id')->on('inventory_batch_balances')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE stock_adjustment_items ADD CONSTRAINT chk_stock_adjustment_items_1 CHECK (quantity_change <> 0)');

        Schema::create('product_cost_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('product_variant_unit_id');
            $table->unsignedInteger('conversion_factor');
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('previous_unit_cost', 15, 4)->nullable();
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('inventory_batch_id')->nullable();
            $table->dateTime('effective_at');
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->dateTime('created_at');

            $table->index(['product_variant_unit_id', 'effective_at'], 'idx_product_cost_histories_pvui_ea');
            $table->index(['product_variant_id', 'effective_at'], 'idx_product_cost_histories_pvi_ea');

            $table->foreign('product_variant_id', 'fk_product_cost_histories_product_variant_id')
                ->references('id')->on('product_variants')->restrictOnDelete();
            $table->foreign('product_variant_unit_id', 'fk_product_cost_histories_product_variant_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
            $table->foreign('inventory_batch_id', 'fk_product_cost_histories_inventory_batch_id')
                ->references('id')->on('inventory_batches')->restrictOnDelete();
            $table->foreign('created_by_admin_id', 'fk_product_cost_histories_created_by_admin_id')
                ->references('id')->on('admins')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_cost_histories');
        Schema::dropIfExists('stock_adjustment_items');
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('inventory_reservations');
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
        Schema::dropIfExists('inventory_transactions');
        Schema::dropIfExists('inventory_stocks');
        Schema::dropIfExists('inventory_batch_balances');
        Schema::dropIfExists('inventory_batches');
    }
};
