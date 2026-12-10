<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 10: promotion scope, targets, customer-group restriction, usage limits and usage records.
 * Existing rows (e.g. CHAO2026) become ORDER-scope, all-groups, unlimited, non-stackable promotions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->string('scope', 20)->default('ORDER')->after('description');
            $table->boolean('is_stackable')->default(false)->after('min_order_amount');
            $table->boolean('applies_to_all_groups')->default(true)->after('is_stackable');
            $table->unsignedInteger('usage_limit_total')->nullable()->after('applies_to_all_groups');
            $table->unsignedInteger('usage_limit_per_customer')->nullable()->after('usage_limit_total');
            $table->unsignedInteger('used_count')->default(0)->after('usage_limit_per_customer');
            $table->unsignedBigInteger('created_by_admin_id')->nullable()->after('ends_at');
        });

        Schema::create('promotion_targets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('promotion_id');
            $table->string('target_type', 20); // PRODUCT | CATEGORY
            $table->unsignedBigInteger('target_id');

            $table->unique(['promotion_id', 'target_type', 'target_id'], 'uq_promotion_targets');
            $table->foreign('promotion_id', 'fk_promotion_targets_promotion_id')
                ->references('id')->on('promotions')->cascadeOnDelete();
        });

        Schema::create('promotion_customer_groups', function (Blueprint $table) {
            $table->unsignedBigInteger('promotion_id');
            $table->unsignedBigInteger('customer_group_id');

            $table->primary(['promotion_id', 'customer_group_id']);
            $table->foreign('promotion_id', 'fk_promotion_groups_promotion_id')
                ->references('id')->on('promotions')->cascadeOnDelete();
            $table->foreign('customer_group_id', 'fk_promotion_groups_group_id')
                ->references('id')->on('customer_groups')->restrictOnDelete();
        });

        Schema::create('promotion_usages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('promotion_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->decimal('discount_amount', 15, 2);
            $table->string('status', 20)->default('APPLIED'); // APPLIED | REVERTED
            $table->dateTime('created_at');
            $table->dateTime('reverted_at')->nullable();

            $table->unique('order_id', 'uq_promotion_usages_order_id');
            $table->index(['promotion_id', 'status'], 'idx_promotion_usages_promotion_status');
            $table->index(['promotion_id', 'customer_id', 'status'], 'idx_promotion_usages_customer');

            $table->foreign('promotion_id', 'fk_promotion_usages_promotion_id')
                ->references('id')->on('promotions')->restrictOnDelete();
            $table->foreign('customer_id', 'fk_promotion_usages_customer_id')
                ->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('order_id', 'fk_promotion_usages_order_id')
                ->references('id')->on('orders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_usages');
        Schema::dropIfExists('promotion_customer_groups');
        Schema::dropIfExists('promotion_targets');
        Schema::table('promotions', function (Blueprint $table) {
            $table->dropColumn([
                'scope', 'is_stackable', 'applies_to_all_groups', 'usage_limit_total',
                'usage_limit_per_customer', 'used_count', 'created_by_admin_id',
            ]);
        });
    }
};
