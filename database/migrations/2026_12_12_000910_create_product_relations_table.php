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
        Schema::create('product_relations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('related_product_id');
            $table->integer('sort_order')->default(0);
            $table->dateTime('created_at');

            $table->unique(['product_id', 'related_product_id'], 'uq_product_relations_pair');
            $table->index(['product_id', 'sort_order', 'id'], 'idx_product_relations_product_sort');
            $table->index('related_product_id', 'idx_product_relations_related_id');

            $table->foreign('product_id', 'fk_product_relations_product_id')
                ->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('related_product_id', 'fk_product_relations_related_product_id')
                ->references('id')->on('products')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE product_relations ADD CONSTRAINT chk_product_relations_no_self CHECK (product_id <> related_product_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('product_relations');
    }
};
