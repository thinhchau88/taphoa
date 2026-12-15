<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipt_images', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('goods_receipt_id');
            $table->string('path', 255);
            $table->string('original_name', 255)->nullable();
            $table->string('caption', 255)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedBigInteger('uploaded_by_admin_id')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->index(['goods_receipt_id', 'sort_order', 'id'], 'idx_goods_receipt_images_receipt_sort');

            $table->foreign('goods_receipt_id', 'fk_goods_receipt_images_goods_receipt_id')
                ->references('id')->on('goods_receipts')->cascadeOnDelete();
            $table->foreign('uploaded_by_admin_id', 'fk_goods_receipt_images_uploaded_by_admin_id')
                ->references('id')->on('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_images');
    }
};
