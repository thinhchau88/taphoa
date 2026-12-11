<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Cheap raw-insert fixtures for query-count tests. They create the minimum rows a page
 * needs to render a realistic list (products with units, barcodes, prices, stock and an
 * image; customers with an address; orders with items, allocations and payments; ...).
 * Every method is additive, so a test can measure, grow the data set and measure again.
 */
final class PerfFixtures
{
    private int $seq = 0;

    private int $categoryId = 0;

    public function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    public function category(): int
    {
        return $this->categoryId = (int) DB::table('categories')->insertGetId([
            'name' => 'Danh mục '.++$this->seq, 'slug' => 'danh-muc-'.$this->seq, 'depth' => 0, 'path' => '/'.$this->seq.'/',
            'is_active' => 1, 'is_featured' => 1, 'featured_sort_order' => $this->seq,
            'created_at' => $this->now(), 'updated_at' => $this->now(),
        ]);
    }

    /**
     * @return array{product: int, variant: int, unit: int, carton: int}
     */
    public function product(?int $categoryId = null): array
    {
        $now = $this->now();
        $n = ++$this->seq;
        $categoryId ??= $this->categoryId ?: $this->category();
        $name = "Sữa tươi Perf {$n}";
        $productId = (int) DB::table('products')->insertGetId([
            'category_id' => $categoryId, 'name' => $name, 'slug' => "perf-{$n}", 'search_name' => "sua tuoi perf {$n}",
            'product_type' => 'SIMPLE', 'track_expiry' => 1, 'status' => 'ACTIVE', 'is_featured' => 1, 'featured_sort_order' => $n,
            'published_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $variantId = (int) DB::table('product_variants')->insertGetId([
            'product_id' => $productId, 'sku' => "PERF{$n}", 'option_signature' => '', 'is_default' => 1, 'status' => 'ACTIVE',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $unitId = (int) DB::table('product_variant_units')->insertGetId([
            'product_variant_id' => $variantId, 'unit_id' => 1, 'conversion_factor' => 1, 'is_basis' => 1, 'is_active' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $cartonId = (int) DB::table('product_variant_units')->insertGetId([
            'product_variant_id' => $variantId, 'unit_id' => 7, 'conversion_factor' => 24, 'is_basis' => 0, 'is_active' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('product_barcodes')->insert([
            ['product_variant_unit_id' => $unitId, 'barcode' => sprintf('893%010d', $unitId), 'is_primary' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['product_variant_unit_id' => $cartonId, 'barcode' => sprintf('893%010d', $cartonId), 'is_primary' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);
        foreach ([$unitId => 20000, $cartonId => 460000] as $id => $price) {
            foreach ([1, 2] as $listId) {
                DB::table('price_list_items')->insert([
                    'price_list_id' => $listId, 'product_variant_unit_id' => $id, 'min_quantity' => 1,
                    'price' => $listId === 1 ? $price : (int) ($price * 0.9), 'starts_at' => '2025-01-01 00:00:00',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        DB::table('product_images')->insert([
            'product_id' => $productId, 'path' => "products/perf-{$n}.jpg", 'sort_order' => 0, 'is_primary' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $batchId = (int) DB::table('inventory_batches')->insertGetId([
            'warehouse_id' => 1, 'product_variant_id' => $variantId, 'batch_code' => "LOT{$n}", 'source_type' => 'GOODS_RECEIPT',
            'expires_on' => gmdate('Y-m-d', time() + 10 * 86400), 'status' => 'ACTIVE', 'received_at' => $now,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $balanceId = (int) DB::table('inventory_batch_balances')->insertGetId([
            'warehouse_id' => 1, 'inventory_batch_id' => $batchId, 'product_variant_id' => $variantId, 'product_variant_unit_id' => $unitId,
            'conversion_factor' => 1, 'on_hand_quantity' => 100, 'reserved_quantity' => 0, 'total_cost' => 1400000,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('inventory_stocks')->insert([
            ['warehouse_id' => 1, 'product_variant_id' => $variantId, 'product_variant_unit_id' => $unitId, 'on_hand_quantity' => 100,
                'reserved_quantity' => 0, 'total_cost' => 1400000, 'last_unit_cost' => 14000, 'average_unit_cost' => 14000,
                'last_received_at' => $now, 'created_at' => $now, 'updated_at' => $now],
            ['warehouse_id' => 1, 'product_variant_id' => $variantId, 'product_variant_unit_id' => $cartonId, 'on_hand_quantity' => 0,
                'reserved_quantity' => 0, 'total_cost' => 0, 'last_unit_cost' => null, 'average_unit_cost' => null,
                'last_received_at' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('inventory_transactions')->insert([
            'warehouse_id' => 1, 'product_variant_id' => $variantId, 'inventory_batch_id' => $batchId, 'inventory_batch_balance_id' => $balanceId,
            'product_variant_unit_id' => $unitId, 'conversion_factor' => 1, 'type' => 'RECEIPT', 'on_hand_change' => 100,
            'basis_quantity_change' => 100, 'cost_change' => 1400000, 'on_hand_after' => 100, 'reserved_after' => 0,
            'total_cost_after' => 1400000, 'source_type' => 'GOODS_RECEIPT', 'source_id' => $batchId, 'actor_type' => 'ADMIN', 'actor_id' => 1,
            'occurred_at' => $now, 'created_at' => $now,
        ]);

        return ['product' => $productId, 'variant' => $variantId, 'unit' => $unitId, 'carton' => $cartonId];
    }

    public function customer(bool $withCredit = false): int
    {
        $now = $this->now();
        $n = ++$this->seq;
        $id = (int) DB::table('customers')->insertGetId([
            'code' => sprintf('KHP%05d', $n), 'customer_group_id' => 1, 'name' => "Nguyễn Văn Perf {$n}", 'search_name' => "nguyen van perf {$n}",
            'phone' => sprintf('09%08d', $n), 'email' => "perf{$n}@example.test", 'password' => 'x', 'status' => 'ACTIVE',
            'credit_enabled' => $withCredit ? 1 : 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('customer_addresses')->insert([
            'customer_id' => $id, 'recipient_name' => "Nguyễn Văn Perf {$n}", 'phone' => sprintf('09%08d', $n), 'address_line' => "{$n} Lê Lợi",
            'district' => 'Quận 1', 'province' => 'TP. Hồ Chí Minh', 'is_default' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        if ($withCredit) {
            $accountId = (int) DB::table('customer_credit_accounts')->insertGetId([
                'customer_id' => $id, 'balance' => 100000, 'total_charged' => 100000, 'total_paid' => 0, 'last_sequence_no' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('customer_debts')->insert([
                'credit_account_id' => $accountId, 'customer_id' => $id, 'source_type' => 'OPENING_BALANCE', 'original_amount' => 100000,
                'settled_amount' => 0, 'status' => 'OPEN', 'opened_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('credit_transactions')->insert([
                'credit_account_id' => $accountId, 'customer_id' => $id, 'sequence_no' => 1, 'type' => 'DEBIT', 'amount' => 100000,
                'balance_after' => 100000, 'actor_type' => 'ADMIN', 'actor_id' => 1, 'occurred_at' => $now, 'created_at' => $now,
            ]);
        }

        return $id;
    }

    /**
     * An order with two lines, allocations, one SALE_ISSUE per line and a succeeded payment.
     *
     * @param  array{product: int, variant: int, unit: int, carton: int}  $a
     * @param  array{product: int, variant: int, unit: int, carton: int}  $b
     */
    public function order(int $customerId, array $a, array $b, string $channel = 'ONLINE', string $status = 'COMPLETED'): int
    {
        $now = $this->now();
        $n = ++$this->seq;
        $customer = DB::table('customers')->where('id', $customerId)->first();
        $orderId = (int) DB::table('orders')->insertGetId([
            'code' => sprintf('DHP%06d', $n), 'channel' => $channel, 'fulfilment_type' => $channel === 'POS' ? 'COUNTER' : 'DELIVERY',
            'customer_id' => $customerId, 'is_walk_in' => 0, 'customer_name' => $customer->name, 'customer_phone' => $customer->phone,
            'customer_email' => $customer->email, 'customer_group_code' => 'RETAIL', 'customer_group_name' => 'Khách lẻ',
            'price_list_id' => 1, 'price_list_code' => 'RETAIL', 'price_list_name' => 'Giá lẻ', 'status' => $status,
            'payment_status' => 'PAID', 'inventory_status' => 'ISSUED', 'debt_status' => 'NONE', 'payment_method_code' => 'CASH',
            'items_subtotal' => 80000, 'grand_total' => 80000, 'paid_amount' => 80000, 'cost_total' => 56000,
            'ordered_at' => $now, 'completed_at' => $now, 'revenue_date' => gmdate('Y-m-d'), 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach ([$a, $b] as $p) {
            $itemId = (int) DB::table('order_items')->insertGetId([
                'order_id' => $orderId, 'product_id' => $p['product'], 'product_variant_id' => $p['variant'], 'product_variant_unit_id' => $p['unit'],
                'sku' => 'PERF', 'product_name' => 'Sữa tươi Perf', 'variant_name' => '', 'unit_name' => 'Cái', 'conversion_factor' => 1,
                'price_list_id' => 1, 'quantity' => 2, 'unit_price' => 20000, 'line_total' => 40000, 'net_amount' => 40000,
                'unit_cost' => 14000, 'cost_total' => 28000, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $balance = DB::table('inventory_batch_balances')->where('product_variant_unit_id', $p['unit'])->first();
            DB::table('order_item_allocations')->insert([
                'order_item_id' => $itemId, 'inventory_batch_id' => $balance->inventory_batch_id, 'inventory_batch_balance_id' => $balance->id,
                'quantity' => 2, 'unit_cost' => 14000, 'total_cost' => 28000, 'created_at' => $now,
            ]);
        }
        DB::table('payments')->insert([
            'code' => sprintf('TTP%06d', $n), 'order_id' => $orderId, 'customer_id' => $customerId, 'direction' => 'IN', 'purpose' => 'ORDER_PAYMENT',
            'payment_method_code' => 'CASH', 'status' => 'SUCCEEDED', 'amount' => 80000, 'paid_at' => $now, 'business_date' => gmdate('Y-m-d'),
            'created_at' => $now, 'updated_at' => $now,
        ]);

        return $orderId;
    }

    public function notificationLog(int $orderId): void
    {
        $now = $this->now();
        $n = ++$this->seq;
        DB::table('notification_logs')->insert([
            'type' => 'ORDER_PAID', 'channel' => 'EMAIL', 'provider' => 'mail:log', 'recipient_type' => 'ADMIN', 'recipient' => "a{$n}@example.test",
            'order_id' => $orderId, 'subject' => 'Đơn mới', 'status' => 'SENT', 'retryable' => 0, 'retry_count' => 0,
            'dedupe_key' => "perf-{$n}", 'sent_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function bankTransaction(?int $orderId = null): void
    {
        $now = $this->now();
        $n = ++$this->seq;
        DB::table('bank_transactions')->insert([
            'bank_reference' => "REF{$n}", 'direction' => 'IN', 'amount' => 80000, 'transferred_at' => $now, 'content' => 'CK don hang',
            'sender_name' => 'NGUYEN VAN A', 'source' => 'MANUAL', 'status' => 'UNMATCHED', 'matched_order_id' => $orderId,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function promotion(): void
    {
        $now = $this->now();
        $n = ++$this->seq;
        $id = (int) DB::table('promotions')->insertGetId([
            'code' => "KM{$n}", 'name' => "Khuyến mãi {$n}", 'scope' => 'ORDER', 'discount_type' => 'PERCENT', 'discount_value' => 5,
            'min_order_amount' => 0, 'is_active' => 1, 'starts_at' => gmdate('Y-m-d H:i:s', time() - 86400),
            'ends_at' => gmdate('Y-m-d H:i:s', time() + 86400 * 30), 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('promotion_targets')->insert(['promotion_id' => $id, 'target_type' => 'CATEGORY', 'target_id' => $this->categoryId ?: 1]);
    }

    public function cartLine(int $customerId, int $unitId): void
    {
        $now = $this->now();
        $cartId = DB::table('carts')->where('customer_id', $customerId)->value('id')
            ?? DB::table('carts')->insertGetId(['customer_id' => $customerId, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('cart_items')->insert(['cart_id' => $cartId, 'product_variant_unit_id' => $unitId, 'quantity' => 1, 'created_at' => $now, 'updated_at' => $now]);
    }
}
