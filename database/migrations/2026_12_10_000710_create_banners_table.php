<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Content management (Phase 10): promotional banners and an order for featured products. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('position', 30);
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

            $table->index(['position', 'is_active', 'sort_order'], 'idx_banners_position_active_sort');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->integer('featured_sort_order')->default(0)->after('is_featured');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('featured_sort_order');
        });
        Schema::dropIfExists('banners');
    }
};
