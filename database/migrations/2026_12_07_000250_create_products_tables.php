<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Product module: products, variants, packaging units, barcodes, images, and attribute links. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->string('name', 255);
            $table->string('slug', 191);
            $table->string('search_name', 255);
            $table->string('short_description', 1000)->nullable();
            $table->longText('description')->nullable();
            $table->string('product_type', 20)->default('SIMPLE');
            $table->boolean('track_expiry')->default(true);
            $table->unsignedSmallInteger('min_shelf_life_days')->default(0);
            $table->unsignedSmallInteger('near_expiry_warning_days')->nullable();
            $table->boolean('is_returnable')->default(true);
            $table->string('status', 20)->default('DRAFT');
            $table->boolean('is_featured')->default(false);
            $table->dateTime('published_at')->nullable();
            $table->string('meta_title', 255)->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();

            $table->unique('slug', 'uq_products_slug');
            $table->index(['category_id', 'status'], 'idx_products_category_id_status');
            $table->index(['brand_id', 'status'], 'idx_products_brand_id_status');
            $table->index(['status', 'published_at'], 'idx_products_status_published_at');
            $table->fullText(['name', 'search_name'], 'ft_products_name_search_name');

            $table->foreign('category_id', 'fk_products_category_id')
                ->references('id')->on('categories')->restrictOnDelete();
            $table->foreign('brand_id', 'fk_products_brand_id')
                ->references('id')->on('brands')->restrictOnDelete();
            $table->foreign('created_by_admin_id', 'fk_products_created_by_admin_id')
                ->references('id')->on('admins')->nullOnDelete();
        });

        Schema::create('product_attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('attribute_id');
            $table->boolean('is_variant_defining')->default(false);
            $table->integer('sort_order')->default(0);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['product_id', 'attribute_id'], 'uq_product_attributes_product_id_attribute_id');
            $table->foreign('product_id', 'fk_product_attributes_product_id')
                ->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('attribute_id', 'fk_product_attributes_attribute_id')
                ->references('id')->on('attributes')->restrictOnDelete();
        });

        Schema::create('product_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('attribute_id');
            $table->unsignedBigInteger('attribute_value_id')->nullable();
            $table->string('text_value', 500)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->index(['product_id', 'attribute_id'], 'idx_product_attribute_values_product_id_attribute_id');
            $table->index(['attribute_value_id', 'product_id'], 'idx_product_attribute_values_attribute_value_id_product_id');
            $table->foreign('product_id', 'fk_product_attribute_values_product_id')
                ->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('attribute_id', 'fk_product_attribute_values_attribute_id')
                ->references('id')->on('attributes')->restrictOnDelete();
            $table->foreign('attribute_value_id', 'fk_product_attribute_values_attribute_value_id')
                ->references('id')->on('attribute_values')->restrictOnDelete();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('sku', 64);
            $table->string('name', 255)->nullable();
            $table->string('option_signature', 255)->default('');
            $table->boolean('is_default')->default(false);
            $table->string('status', 20)->default('ACTIVE');
            $table->unsignedInteger('low_stock_threshold')->nullable();
            $table->unsignedInteger('weight_grams')->nullable();
            $table->integer('sort_order')->default(0);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();

            $table->unique('sku', 'uq_product_variants_sku');
            $table->unique(['product_id', 'option_signature'], 'uq_product_variants_product_id_option_signature');
            $table->index(['product_id', 'status'], 'idx_product_variants_product_id_status');

            $table->foreign('product_id', 'fk_product_variants_product_id')
                ->references('id')->on('products')->restrictOnDelete();
        });

        Schema::create('product_variant_attribute_values', function (Blueprint $table) {
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('attribute_id');
            $table->unsignedBigInteger('attribute_value_id');

            $table->primary(['product_variant_id', 'attribute_id']);
            $table->index(['attribute_value_id', 'product_variant_id'], 'idx_product_variant_attribute_values_avi_pvi');
            $table->foreign('product_variant_id', 'fk_product_variant_attribute_values_product_variant_id')
                ->references('id')->on('product_variants')->cascadeOnDelete();
            $table->foreign('attribute_id', 'fk_product_variant_attribute_values_attribute_id')
                ->references('id')->on('attributes')->restrictOnDelete();
            $table->foreign('attribute_value_id', 'fk_product_variant_attribute_values_attribute_value_id')
                ->references('id')->on('attribute_values')->restrictOnDelete();
        });

        Schema::create('product_variant_units', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_id');
            $table->unsignedBigInteger('unit_id');
            $table->unsignedInteger('conversion_factor')->default(1);
            $table->boolean('is_basis')->default(false);
            // NULL unless this unit is the variant's reconciliation basis; unique => one basis per variant.
            $table->unsignedBigInteger('basis_key')->nullable()->storedAs('IF(is_basis = 1, product_variant_id, NULL)');
            $table->string('sku', 64)->nullable();
            $table->decimal('default_purchase_cost', 15, 4)->nullable();
            $table->decimal('min_sale_price', 15, 2)->nullable();
            $table->boolean('is_sellable_online')->default(true);
            $table->boolean('is_sellable_pos')->default(true);
            $table->boolean('is_purchasable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('basis_key', 'uq_product_variant_units_basis_key');
            $table->unique('sku', 'uq_product_variant_units_sku');
            $table->unique(['product_variant_id', 'unit_id'], 'uq_product_variant_units_product_variant_id_unit_id');
            $table->unique(['id', 'product_variant_id'], 'uq_product_variant_units_id_product_variant_id');

            $table->foreign('product_variant_id', 'fk_product_variant_units_product_variant_id')
                ->references('id')->on('product_variants')->restrictOnDelete();
            $table->foreign('unit_id', 'fk_product_variant_units_unit_id')
                ->references('id')->on('units')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE product_variant_units ADD CONSTRAINT chk_product_variant_units_1 CHECK (conversion_factor >= 1)');
        DB::statement('ALTER TABLE product_variant_units ADD CONSTRAINT chk_product_variant_units_2 CHECK (is_basis = 0 OR conversion_factor = 1)');

        Schema::create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_variant_unit_id');
            $table->string('barcode', 64);
            $table->boolean('is_primary')->default(false);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('barcode', 'uq_product_barcodes_barcode');
            $table->foreign('product_variant_unit_id', 'fk_product_barcodes_product_variant_unit_id')
                ->references('id')->on('product_variant_units')->cascadeOnDelete();
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->string('path', 255);
            $table->string('alt_text', 255)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->index(['product_id', 'sort_order'], 'idx_product_images_product_id_sort_order');
            $table->foreign('product_id', 'fk_product_images_product_id')
                ->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('product_variant_id', 'fk_product_images_product_variant_id')
                ->references('id')->on('product_variants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('product_barcodes');
        Schema::dropIfExists('product_variant_units');
        Schema::dropIfExists('product_variant_attribute_values');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_attribute_values');
        Schema::dropIfExists('product_attributes');
        Schema::dropIfExists('products');
    }
};
