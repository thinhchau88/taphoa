<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_conversions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->unsignedBigInteger('warehouse_id');
            $table->string('reason', 255);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('reverses_conversion_id')->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->decimal('total_cost_moved', 15, 2)->default(0);
            $table->unsignedBigInteger('created_by_admin_id');
            $table->dateTime('converted_at');
            $table->dateTime('created_at');

            $table->unique('code', 'uq_stock_conversions_code');
            $table->unique('reverses_conversion_id', 'uq_stock_conversions_reverses_conversion_id');
            $table->unique('idempotency_key', 'uq_stock_conversions_idempotency_key');
            $table->index('converted_at', 'idx_stock_conversions_converted_at');

            $table->foreign('warehouse_id', 'fk_stock_conversions_warehouse_id')
                ->references('id')->on('warehouses')->restrictOnDelete();
            $table->foreign('order_id', 'fk_stock_conversions_order_id')
                ->references('id')->on('orders')->restrictOnDelete();
            $table->foreign('reverses_conversion_id', 'fk_stock_conversions_reverses_conversion_id')
                ->references('id')->on('stock_conversions')->restrictOnDelete();
            $table->foreign('created_by_admin_id', 'fk_stock_conversions_created_by_admin_id')
                ->references('id')->on('admins')->restrictOnDelete();
        });

        Schema::create('stock_conversion_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stock_conversion_id');
            $table->unsignedSmallInteger('line_no');
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('inventory_batch_id');
            $table->unsignedBigInteger('source_variant_unit_id');
            $table->string('source_unit_name', 50);
            $table->unsignedInteger('source_conversion_factor');
            $table->unsignedInteger('source_quantity');
            $table->unsignedBigInteger('target_variant_unit_id');
            $table->string('target_unit_name', 50);
            $table->unsignedInteger('target_conversion_factor');
            $table->unsignedInteger('target_quantity');
            $table->unsignedBigInteger('basis_quantity');
            $table->decimal('cost_amount', 15, 2);
            $table->unsignedBigInteger('source_balance_id');
            $table->unsignedBigInteger('target_balance_id');
            $table->dateTime('created_at');

            $table->unique(['stock_conversion_id', 'line_no'], 'uq_stock_conversion_items_stock_conversion_id_line_no');

            $table->foreign('stock_conversion_id', 'fk_stock_conversion_items_stock_conversion_id')
                ->references('id')->on('stock_conversions')->restrictOnDelete();
            $table->foreign('product_variant_id', 'fk_stock_conversion_items_product_variant_id')
                ->references('id')->on('product_variants')->restrictOnDelete();
            $table->foreign('inventory_batch_id', 'fk_stock_conversion_items_inventory_batch_id')
                ->references('id')->on('inventory_batches')->restrictOnDelete();
            $table->foreign('source_variant_unit_id', 'fk_stock_conversion_items_source_variant_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
            $table->foreign('target_variant_unit_id', 'fk_stock_conversion_items_target_variant_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
            $table->foreign('source_balance_id', 'fk_stock_conversion_items_source_balance_id')
                ->references('id')->on('inventory_batch_balances')->restrictOnDelete();
            $table->foreign('target_balance_id', 'fk_stock_conversion_items_target_balance_id')
                ->references('id')->on('inventory_batch_balances')->restrictOnDelete();
            $table->foreign(['source_variant_unit_id', 'product_variant_id'], 'fk_stock_conversion_items_svui_pvi')
                ->references(['id', 'product_variant_id'])->on('product_variant_units')->restrictOnDelete();
            $table->foreign(['target_variant_unit_id', 'product_variant_id'], 'fk_stock_conversion_items_tvui_pvi')
                ->references(['id', 'product_variant_id'])->on('product_variant_units')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE stock_conversion_items ADD CONSTRAINT chk_stock_conversion_items_1 CHECK (source_variant_unit_id <> target_variant_unit_id)');
        DB::statement('ALTER TABLE stock_conversion_items ADD CONSTRAINT chk_stock_conversion_items_2 CHECK (source_quantity > 0 AND target_quantity > 0)');
        DB::statement('ALTER TABLE stock_conversion_items ADD CONSTRAINT chk_stock_conversion_items_3 CHECK (source_quantity * source_conversion_factor = target_quantity * target_conversion_factor)');
        DB::statement('ALTER TABLE stock_conversion_items ADD CONSTRAINT chk_stock_conversion_items_4 CHECK (basis_quantity = source_quantity * source_conversion_factor)');
        DB::statement('ALTER TABLE stock_conversion_items ADD CONSTRAINT chk_stock_conversion_items_5 CHECK (cost_amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_conversion_items');
        Schema::dropIfExists('stock_conversions');
    }
};
