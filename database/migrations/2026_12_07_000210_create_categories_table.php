<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Category module: hierarchical product category tree. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name', 150);
            $table->string('slug', 191);
            $table->text('description')->nullable();
            $table->string('image_path', 255)->nullable();
            $table->unsignedTinyInteger('depth')->default(0);
            $table->string('path', 255)->default('/');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->integer('featured_sort_order')->default(0);
            $table->string('meta_title', 255)->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();

            $table->unique('slug', 'uq_categories_slug');
            $table->index(['parent_id', 'sort_order'], 'idx_categories_parent_id_sort_order');
            $table->index(['is_featured', 'featured_sort_order'], 'idx_categories_is_featured_featured_sort_order');
            $table->index('path', 'idx_categories_path');

            $table->foreign('parent_id', 'fk_categories_parent_id')
                ->references('id')->on('categories')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
