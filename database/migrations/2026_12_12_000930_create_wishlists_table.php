<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('product_id');
            $table->dateTime('created_at');

            $table->unique(['customer_id', 'product_id'], 'uq_wishlists_customer_product');
            $table->index(['customer_id', 'created_at', 'id'], 'idx_wishlists_customer_created');

            $table->foreign('customer_id', 'fk_wishlists_customer_id')
                ->references('id')->on('customers')->cascadeOnDelete();
            $table->foreign('product_id', 'fk_wishlists_product_id')
                ->references('id')->on('products')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wishlists');
    }
};
