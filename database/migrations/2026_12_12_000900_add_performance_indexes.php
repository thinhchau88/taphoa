<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 12 performance review: the only index that EXPLAIN + timing on 50,000 orders showed to be missing
 * (see docs/performance.md, "Slow queries").
 *
 * `orders.ordered_at` had no index of its own. Every admin order list (ORDER BY ordered_at DESC, id DESC
 * LIMIT 20), the date-range filter and the dashboard's "orders since the start of today" read all rows and
 * filesorted them (type ALL, "Using filesort", about 49k rows). The composite indexes that start with
 * `channel`, `customer_id` or `payment_status` cannot serve those queries.
 *
 * Measured on MariaDB 10.4 (50,000 orders, 1 GB buffer pool, median of 9 runs):
 *   admin order list           24.3 ms -> 0.9 ms
 *   date range + status        32.2 ms -> 1.2 ms
 *   payment_status filter      13.6 ms -> 1.7 ms
 *   dashboard orders today     22.9 ms -> 0.8 ms
 * The `q` text search (LIKE '%x%' on code, name, phone) cannot use any index and is unchanged in intent;
 * see the note in docs/performance.md about its plan on MariaDB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index('ordered_at', 'idx_orders_ordered_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('idx_orders_ordered_at');
        });
    }
};
