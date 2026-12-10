<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Supplier module: suppliers and purchase orders. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 200);
            $table->string('search_name', 200);
            $table->string('contact_name', 150)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('tax_code', 20)->nullable();
            $table->string('address', 255)->nullable();
            $table->text('note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();

            $table->unique('code', 'uq_suppliers_code');
            $table->index('search_name', 'idx_suppliers_search_name');
            $table->index('phone', 'idx_suppliers_phone');
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->string('status', 30)->default('DRAFT');
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->decimal('subtotal_amount', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by_admin_id');
            $table->dateTime('ordered_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_purchase_orders_code');
            $table->index(['supplier_id', 'order_date'], 'idx_purchase_orders_supplier_id_order_date');
            $table->index(['status', 'order_date'], 'idx_purchase_orders_status_order_date');

            $table->foreign('supplier_id', 'fk_purchase_orders_supplier_id')
                ->references('id')->on('suppliers')->restrictOnDelete();
            $table->foreign('warehouse_id', 'fk_purchase_orders_warehouse_id')
                ->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('created_by_admin_id', 'fk_purchase_orders_created_by_admin_id')
                ->references('id')->on('admins')->restrictOnDelete();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_order_id');
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('product_variant_unit_id');
            $table->string('unit_name', 50);
            $table->unsignedInteger('conversion_factor');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('basis_quantity');
            $table->unsignedInteger('received_basis_quantity')->default(0);
            $table->decimal('unit_cost', 15, 4);
            $table->decimal('line_total', 15, 2);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['purchase_order_id', 'product_variant_unit_id'], 'uq_purchase_order_items_poi_pvui');

            $table->foreign('purchase_order_id', 'fk_purchase_order_items_purchase_order_id')
                ->references('id')->on('purchase_orders')->restrictOnDelete();
            $table->foreign('product_variant_id', 'fk_purchase_order_items_product_variant_id')
                ->references('id')->on('product_variants')->restrictOnDelete();
            $table->foreign('product_variant_unit_id', 'fk_purchase_order_items_product_variant_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
            $table->foreign(['product_variant_unit_id', 'product_variant_id'], 'fk_purchase_order_items_pvui_pvi')
                ->references(['id', 'product_variant_id'])->on('product_variant_units')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT chk_purchase_order_items_1 CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('suppliers');
    }
};
