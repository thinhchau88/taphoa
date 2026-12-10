<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Storefront tables: persistent carts, customer addresses, homepage sliders, promotions. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('session_id', 120)->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('customer_id', 'uq_carts_customer_id');
            $table->unique('session_id', 'uq_carts_session_id');

            $table->foreign('customer_id', 'fk_carts_customer_id')
                ->references('id')->on('customers')->cascadeOnDelete();
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cart_id');
            $table->unsignedBigInteger('product_variant_unit_id');
            $table->unsignedInteger('quantity');
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['cart_id', 'product_variant_unit_id'], 'uq_cart_items_cart_unit');

            $table->foreign('cart_id', 'fk_cart_items_cart_id')
                ->references('id')->on('carts')->cascadeOnDelete();
            $table->foreign('product_variant_unit_id', 'fk_cart_items_unit_id')
                ->references('id')->on('product_variant_units')->restrictOnDelete();
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->string('recipient_name', 150);
            $table->string('phone', 20);
            $table->string('address_line', 300);
            $table->string('ward', 120)->nullable();
            $table->string('district', 120)->nullable();
            $table->string('province', 120)->nullable();
            $table->boolean('is_default')->default(false);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->index(['customer_id', 'is_default'], 'idx_customer_addresses_customer_default');

            $table->foreign('customer_id', 'fk_customer_addresses_customer_id')
                ->references('id')->on('customers')->cascadeOnDelete();
        });

        Schema::create('sliders', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('subtitle', 400)->nullable();
            $table->string('image_path', 300)->nullable();
            $table->string('link_url', 300)->nullable();
            $table->string('button_text', 80)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->index(['is_active', 'sort_order'], 'idx_sliders_active_sort');
        });

        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('name', 200);
            $table->string('description', 500)->nullable();
            $table->string('discount_type', 20);
            $table->decimal('discount_value', 15, 2);
            $table->decimal('min_order_amount', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_promotions_code');
            $table->index(['is_active', 'starts_at', 'ends_at'], 'idx_promotions_active_dates');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('sliders');
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');
    }
};
