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
        Schema::table('product_variants', function (Blueprint $table) {
            $table->unique(['id', 'product_id'], 'uq_product_variants_id_product_id');
        });

        Schema::create('product_discounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->unsignedBigInteger('product_variant_unit_id')->nullable();
            $table->string('discount_type', 16);
            $table->decimal('discount_value', 15, 2);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->unsignedBigInteger('updated_by_admin_id')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->index(['product_id', 'is_active', 'starts_at', 'ends_at'], 'idx_product_discounts_lookup');
            $table->index(['product_variant_unit_id', 'is_active', 'starts_at', 'ends_at'], 'idx_product_discounts_unit_lookup');

            $table->foreign('product_id', 'fk_product_discounts_product_id')
                ->references('id')->on('products')->restrictOnDelete();
            $table->foreign(['product_variant_id', 'product_id'], 'fk_product_discounts_variant_product')
                ->references(['id', 'product_id'])->on('product_variants')->restrictOnDelete();
            $table->foreign(['product_variant_unit_id', 'product_variant_id'], 'fk_product_discounts_unit_variant')
                ->references(['id', 'product_variant_id'])->on('product_variant_units')->restrictOnDelete();
            $table->foreign('created_by_admin_id', 'fk_product_discounts_created_by')
                ->references('id')->on('admins')->nullOnDelete();
            $table->foreign('updated_by_admin_id', 'fk_product_discounts_updated_by')
                ->references('id')->on('admins')->nullOnDelete();
        });

        DB::statement("ALTER TABLE product_discounts ADD CONSTRAINT chk_product_discounts_type CHECK (discount_type IN ('PERCENT', 'FIXED'))");
        DB::statement('ALTER TABLE product_discounts ADD CONSTRAINT chk_product_discounts_value_pos CHECK (discount_value > 0)');
        DB::statement("ALTER TABLE product_discounts ADD CONSTRAINT chk_product_discounts_percent_max CHECK (discount_type <> 'PERCENT' OR discount_value <= 100)");
        DB::statement('ALTER TABLE product_discounts ADD CONSTRAINT chk_product_discounts_dates CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at)');
        DB::statement('ALTER TABLE product_discounts ADD CONSTRAINT chk_product_discounts_unit_pair CHECK ((product_variant_id IS NULL AND product_variant_unit_id IS NULL) OR (product_variant_id IS NOT NULL AND product_variant_unit_id IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('product_discounts');

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropUnique('uq_product_variants_id_product_id');
        });
    }
};
