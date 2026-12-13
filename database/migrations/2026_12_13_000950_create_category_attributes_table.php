<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_attributes', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('attribute_id');
            $table->integer('sort_order')->default(0);
            $table->dateTime('created_at');

            $table->primary(['category_id', 'attribute_id'], 'pk_category_attributes');
            $table->index('attribute_id', 'idx_category_attributes_attribute_id');

            $table->foreign('category_id', 'fk_category_attributes_category_id')
                ->references('id')->on('categories')->cascadeOnDelete();
            $table->foreign('attribute_id', 'fk_category_attributes_attribute_id')
                ->references('id')->on('attributes')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_attributes');
    }
};
