<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Pricing module: append-only versioned selling prices per list, selling unit, and quantity tier. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_list_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('price_list_id');
            $table->unsignedBigInteger('product_variant_unit_id');
            $table->unsignedInteger('min_quantity')->default(1);
            $table->decimal('price', 15, 2);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->unsignedBigInteger('closed_by_admin_id')->nullable();
            $table->string('change_reason', 255)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['price_list_id', 'product_variant_unit_id', 'min_quantity', 'starts_at'], 'uq_price_list_items_pli_pvui_mq_sa');
            $table->index(['product_variant_unit_id', 'price_list_id', 'min_quantity', 'starts_at'], 'idx_price_list_items_pvui_pli_mq_sa');
            $table->index(['price_list_id', 'ends_at'], 'idx_price_list_items_price_list_id_ends_at');

            $table->foreign('price_list_id', 'fk_price_list_items_price_list_id')
                ->references('id')->on('price_lists')->restrictOnDelete();
            $table->foreign('product_variant_unit_id', 'fk_price_list_items_product_variant_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
            $table->foreign('created_by_admin_id', 'fk_price_list_items_created_by_admin_id')
                ->references('id')->on('admins')->nullOnDelete();
            $table->foreign('closed_by_admin_id', 'fk_price_list_items_closed_by_admin_id')
                ->references('id')->on('admins')->nullOnDelete();
        });

        DB::statement('ALTER TABLE price_list_items ADD CONSTRAINT chk_price_list_items_1 CHECK (price >= 0)');
        DB::statement('ALTER TABLE price_list_items ADD CONSTRAINT chk_price_list_items_2 CHECK (min_quantity > 0)');
        DB::statement('ALTER TABLE price_list_items ADD CONSTRAINT chk_price_list_items_3 CHECK (ends_at IS NULL OR ends_at > starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('price_list_items');
    }
};
