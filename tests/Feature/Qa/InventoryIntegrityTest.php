<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Inventory\Contracts\StockAdjustmentPort;
use App\Modules\Inventory\Contracts\StockAllocator;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Inventory\DTOs\ReservationPieceData;
use App\Modules\Inventory\Enums\BatchStatus;
use App\Modules\Inventory\Enums\StockAdjustmentType;
use App\Modules\Inventory\Models\InventoryBatch;
use App\Modules\Inventory\Models\InventoryBatchBalance;
use App\Modules\Inventory\Models\InventoryReservation;
use App\Modules\Inventory\Models\InventoryStock;
use App\Modules\Inventory\Models\InventoryTransaction;
use App\Modules\Order\Contracts\OrderPort;
use App\Modules\Order\Enums\OrderInventoryStatus;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Order\Models\Order;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Sales\DTOs\SaleLineInput;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Qa\Support\Reconciler;

/**
 * Phase 12 §3 — inventory validation: receiving, FEFO, batch allocation, reservations,
 * cancellation, returns, duplicate processing and negative-stock prevention.
 */
class InventoryIntegrityTest extends QaTestCase
{
    private function assertReconciles(): void
    {
        $violations = Reconciler::violations();
        $this->assertSame([], $violations, "Reconciliation violations:\n".implode("\n", $violations));
    }

    private function stock(int $unitId): InventoryStock
    {
        return InventoryStock::query()->where('product_variant_unit_id', $unitId)->sole();
    }

    /** @return array<string, array{on_hand: int, reserved: int, cost: int}> keyed by batch code */
    private function balances(int $unitId): array
    {
        $out = [];
        foreach (InventoryBatchBalance::query()->with('batch')->where('product_variant_unit_id', $unitId)->orderBy('id')->get() as $b) {
            $out[$b->batch->batch_code] = [
                'on_hand' => $b->on_hand_quantity,
                'reserved' => $b->reserved_quantity,
                'cost' => (int) round((float) $b->total_cost),
            ];
        }

        return $out;
    }

    public function test_multi_unit_receiving_builds_one_batch_with_a_balance_per_unit_and_a_consistent_ledger(): void
    {
        ['can' => $can, 'carton' => $carton, 'variantId' => $variantId] = $this->beerProduct('INV-MU', 25000, 560000);
        $exp = now()->addMonths(3)->toDateString();

        $this->receive([
            ['variant_unit_id' => $carton, 'quantity' => 3, 'unit_cost' => 470000, 'batch_code' => 'MU1', 'expires_on' => $exp],
            ['variant_unit_id' => $can, 'quantity' => 12, 'unit_cost' => 19999, 'batch_code' => 'MU1', 'expires_on' => $exp],
        ]);

        // one batch for the variant, two unit balances
        $this->assertSame(1, InventoryBatch::query()->where('product_variant_id', $variantId)->count());
        $this->assertSame(['MU1' => ['on_hand' => 3, 'reserved' => 0, 'cost' => 1410000]], $this->balances($carton));
        $this->assertSame(['MU1' => ['on_hand' => 12, 'reserved' => 0, 'cost' => 239988]], $this->balances($can));

        // each ledger row converts to basis units with the unit's factor
        $tx = InventoryTransaction::query()->where('product_variant_unit_id', $carton)->sole();
        $this->assertSame(3 * 24, (int) $tx->basis_quantity_change);
        $this->assertSame(12, (int) InventoryTransaction::query()->where('product_variant_unit_id', $can)->sole()->basis_quantity_change);

        // units are stocked independently: nothing converts silently
        $stock = app(StockQuery::class);
        $this->assertSame(3, $stock->availability($carton)->availableQuantity);
        $this->assertSame(12, $stock->availability($can)->availableQuantity);

        // same batch code with a different expiry is refused (a batch has one expiry)
        try {
            $this->receive([['variant_unit_id' => $can, 'quantity' => 1, 'unit_cost' => 1000, 'batch_code' => 'MU1', 'expires_on' => now()->addMonths(5)->toDateString()]]);
            $this->fail('Expected batch expiry mismatch');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.batch_expiry_mismatch', $e->errorCode());
        }

        // invalid receipts are rejected without touching stock
        foreach ([['quantity' => 0, 'unit_cost' => 1000, 'code' => 'inventory.invalid_quantity'], ['quantity' => 1, 'unit_cost' => -5, 'code' => 'inventory.negative_cost']] as $bad) {
            try {
                $this->receive([['variant_unit_id' => $can, 'quantity' => $bad['quantity'], 'unit_cost' => $bad['unit_cost'], 'batch_code' => 'BAD', 'expires_on' => $exp]]);
                $this->fail('Expected '.$bad['code']);
            } catch (BusinessException $e) {
                $this->assertSame($bad['code'], $e->errorCode());
            }
        }
        $this->assertSame(12, $stock->availability($can)->onHandQuantity);

        $this->assertReconciles();
    }

    public function test_fefo_allocates_earliest_expiry_first_per_unit_and_skips_expired_and_blocked_batches(): void
    {
        ['can' => $can, 'carton' => $carton] = $this->beerProduct('INV-FEFO', 25000, 560000);
        $this->receive([
            ['variant_unit_id' => $carton, 'quantity' => 2, 'unit_cost' => 400000, 'batch_code' => 'X-30D', 'expires_on' => $this->day(30)],
            ['variant_unit_id' => $carton, 'quantity' => 1, 'unit_cost' => 300000, 'batch_code' => 'Y-10D', 'expires_on' => $this->day(10)],
            ['variant_unit_id' => $carton, 'quantity' => 5, 'unit_cost' => 200000, 'batch_code' => 'Z-NONE', 'expires_on' => null],
            ['variant_unit_id' => $carton, 'quantity' => 4, 'unit_cost' => 100000, 'batch_code' => 'E-EXPIRED', 'expires_on' => $this->day(-1)],
            ['variant_unit_id' => $carton, 'quantity' => 6, 'unit_cost' => 100000, 'batch_code' => 'K-BLOCKED', 'expires_on' => $this->day(5)],
            ['variant_unit_id' => $can, 'quantity' => 10, 'unit_cost' => 20000, 'batch_code' => 'CAN-1', 'expires_on' => $this->day(60)],
        ]);
        InventoryBatch::query()->where('batch_code', 'K-BLOCKED')->update(['status' => BatchStatus::BLOCKED->value, 'block_reason' => 'QA recall']);

        $allocator = app(StockAllocator::class);

        // 5 cartons: Y-10D (1) -> X-30D (2) -> Z-NONE (2); the expired (4) and blocked (6) batches are never touched
        $pieces = $allocator->allocateAndIssue('QA_ISSUE', 1, [['variant_unit_id' => $carton, 'quantity' => 5]], $this->admin->id);
        $codes = array_map(fn ($p): string => InventoryBatch::query()->findOrFail($p->batchId)->batch_code, $pieces);
        $this->assertSame(['Y-10D', 'X-30D', 'Z-NONE'], $codes);
        $this->assertSame([1, 2, 2], array_map(fn ($p): int => $p->quantity, $pieces));
        $this->assertSame([300000, 800000, 400000], array_map(fn ($p): int => $p->costAmount?->amount() ?? -1, $pieces));

        // cans were not touched by a carton sale
        $this->assertSame(['CAN-1' => ['on_hand' => 10, 'reserved' => 0, 'cost' => 200000]], $this->balances($can));

        // remaining sellable cartons: Z-NONE 3. Asking for 4 fails although 10 cartons still sit in dead batches
        $stock = app(StockQuery::class)->availability($carton);
        $this->assertSame(13, $stock->onHandQuantity); // 3 + 4 expired + 6 blocked
        try {
            $allocator->allocateAndIssue('QA_ISSUE', 2, [['variant_unit_id' => $carton, 'quantity' => 4]], $this->admin->id);
            $this->fail('Expected insufficient stock');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.insufficient_stock', $e->errorCode());
        }
        $this->assertSame(13, app(StockQuery::class)->availability($carton)->onHandQuantity);
        $this->assertSame(['E-EXPIRED' => 4, 'K-BLOCKED' => 6], collect($this->balances($carton))->only(['E-EXPIRED', 'K-BLOCKED'])->map(fn ($b) => $b['on_hand'])->all());

        // the checkout path enforces the same rule atomically: nothing is created when only dead stock remains
        $this->sales()->placePosOrder($this->posRequest($this->walkIn(), [new SaleLineInput($carton, 3)], [$this->pay('CASH', '1680000')]));
        $ordersBefore = Order::query()->count();
        $txBefore = InventoryTransaction::query()->count();
        try {
            $this->sales()->placePosOrder($this->posRequest($this->walkIn(), [new SaleLineInput($carton, 1)], [$this->pay('CASH', '560000')]));
            $this->fail('A POS sale must not issue expired or blocked stock');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.insufficient_stock', $e->errorCode());
        }
        $this->assertSame($ordersBefore, Order::query()->count());
        $this->assertSame($txBefore, InventoryTransaction::query()->count());
        $this->assertSame(0, (int) DB::table('payments')->where('amount', 560000)->count());

        $this->assertReconciles();
    }

    public function test_cost_is_consumed_exactly_when_it_does_not_divide_evenly(): void
    {
        $unit = $this->simpleProduct('INV-ODD', 500000);
        // one batch received twice at different costs: 1 x 100,000 + 2 x 100,001 = 300,002 for 3 units (100,000.67 each)
        $expires = $this->day(90);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 1, 'unit_cost' => 100000, 'batch_code' => 'ODD', 'expires_on' => $expires]]);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 2, 'unit_cost' => 100001, 'batch_code' => 'ODD', 'expires_on' => $expires]]);
        $this->assertSame(['ODD' => ['on_hand' => 3, 'reserved' => 0, 'cost' => 300002]], $this->balances($unit));

        $allocator = app(StockAllocator::class);
        $costs = [];
        foreach ([1, 2, 3] as $ref) {
            $costs[] = $allocator->allocateAndIssue('QA_ODD', $ref, [['variant_unit_id' => $unit, 'quantity' => 1]], $this->admin->id)[0]->costAmount?->amount();
        }
        // 300,002 x 1/3 = 100,000.67 -> 100,001 ; 200,001 x 1/2 = 100,000.5 -> 100,001 (half-up) ; the last unit takes the remainder 100,000
        $this->assertSame([100001, 100001, 100000], $costs);
        $this->assertSame(300002, array_sum($costs));
        $this->assertSame(['ODD' => ['on_hand' => 0, 'reserved' => 0, 'cost' => 0]], $this->balances($unit));

        $this->assertReconciles();
    }

    public function test_two_lines_of_the_same_unit_each_get_their_own_allocations_and_cost(): void
    {
        $unit = $this->simpleProduct('INV-2LINES', 100000);
        $this->receive([
            ['variant_unit_id' => $unit, 'quantity' => 2, 'unit_cost' => 50000, 'batch_code' => 'TL-A', 'expires_on' => $this->day(15)],
            ['variant_unit_id' => $unit, 'quantity' => 5, 'unit_cost' => 53000, 'batch_code' => 'TL-B', 'expires_on' => $this->day(45)],
        ]);

        // the same product is on two lines (3 + 2) with different discounts: 5 units over two batches (2 from TL-A, 3 from TL-B)
        $order = $this->sales()->placePosOrder($this->posRequest($this->walkIn(), [
            new SaleLineInput($unit, 3, manualDiscountAmount: '30000'),
            new SaleLineInput($unit, 2),
        ], [$this->pay('CASH', '470000')], key: 'inv-2lines'));
        $this->assertSame('470000.00', $order->grandTotal);

        $items = Order::query()->with('items.allocations')->findOrFail($order->id)->items->sortBy('id')->values();
        // line 1 (3 units) = TL-A 2 x 50,000 + TL-B 1 x 53,000 ; line 2 (2 units) = TL-B 2 x 53,000
        $this->assertSame(3, (int) $items[0]->allocations->sum('quantity'));
        $this->assertSame(2, (int) $items[1]->allocations->sum('quantity'));
        $this->assertSame('153000.00', $items[0]->cost_total);
        $this->assertSame('106000.00', $items[1]->cost_total);
        $this->assertSame('259000.00', $order->costTotal);

        // cancelling returns every allocation to its batch at the cost that was taken
        $this->sales()->cancelOrder($order->id, 'Khách trả lại', AuditLogger::ACTOR_ADMIN, $this->admin->id, $this->admin->name);
        $this->assertSame(['TL-A' => ['on_hand' => 2, 'reserved' => 0, 'cost' => 100000], 'TL-B' => ['on_hand' => 5, 'reserved' => 0, 'cost' => 265000]], $this->balances($unit));
        $this->assertReconciles();
    }

    public function test_a_piece_spanning_two_lines_of_the_same_unit_is_split_with_its_cost_to_the_dong(): void
    {
        $unit = $this->simpleProduct('INV-SPLIT', 100000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 10, 'unit_cost' => 50000, 'batch_code' => 'SP-A', 'expires_on' => $this->day(30)]]);
        $order = $this->sales()->placeOnlineOrder($this->onlineRequest($this->customer('Khách tách dòng'), [new SaleLineInput($unit, 3), new SaleLineInput($unit, 2)], key: 'inv-split'));
        $balance = InventoryBatchBalance::query()->where('product_variant_unit_id', $unit)->sole();

        // one issued piece of 5 units costing 250,001 must be shared by the two lines (3 + 2)
        $piece = new ReservationPieceData(0, $unit, $balance->inventory_batch_id, $balance->id, 5, Money::of(250001));
        $recorded = app(OrderPort::class)->recordItemAllocations($order->id, [$piece]);

        $items = Order::query()->with('items.allocations')->findOrFail($order->id)->items->sortBy('id')->values();
        $this->assertSame([3, 2], [(int) $items[0]->allocations->sum('quantity'), (int) $items[1]->allocations->sum('quantity')]);
        // 250,001 x 3/5 = 150,000.6 -> 150,001 ; the last part takes the remainder 100,000
        $this->assertSame(['150001.00', '100000.00'], [$items[0]->cost_total, $items[1]->cost_total]);
        $this->assertSame('250001.00', $recorded->costTotal);
    }

    public function test_reservation_blocks_overselling_and_cancellation_releases_exactly(): void
    {
        $unit = $this->simpleProduct('INV-RES', 100000);
        $this->receive([
            ['variant_unit_id' => $unit, 'quantity' => 3, 'unit_cost' => 60000, 'batch_code' => 'R-A', 'expires_on' => $this->day(20)],
            ['variant_unit_id' => $unit, 'quantity' => 4, 'unit_cost' => 62000, 'batch_code' => 'R-B', 'expires_on' => $this->day(50)],
        ]);
        $c1 = $this->customer('Khách A');
        $c2 = $this->customer('Khách B');

        // order 1 reserves 5 across both batches (3 + 2), leaving 2
        $o1 = $this->sales()->placeOnlineOrder($this->onlineRequest($c1, [new SaleLineInput($unit, 5)], key: 'inv-res-1'));
        $this->assertSame(OrderInventoryStatus::RESERVED, $o1->inventoryStatus);
        $this->assertSame(['R-A' => ['on_hand' => 3, 'reserved' => 3, 'cost' => 180000], 'R-B' => ['on_hand' => 4, 'reserved' => 2, 'cost' => 248000]], $this->balances($unit));
        $this->assertSame([7, 5, 2], [$this->stock($unit)->on_hand_quantity, $this->stock($unit)->reserved_quantity, $this->stock($unit)->available_quantity]);
        $this->assertSame(2, InventoryReservation::query()->where('status', 'ACTIVE')->count());

        // order 2 wants 3 but only 2 are free -> rejected, nothing reserved
        try {
            $this->sales()->placeOnlineOrder($this->onlineRequest($c2, [new SaleLineInput($unit, 3)], key: 'inv-res-2'));
            $this->fail('Expected insufficient stock');
        } catch (BusinessException $e) {
            $this->assertSame('sales.insufficient_stock', $e->errorCode());
        }
        $this->assertSame(5, $this->stock($unit)->reserved_quantity);
        $this->assertNull(Order::query()->where('idempotency_key', 'inv-res-2')->first());

        // order 2 takes the last 2; stock is now fully reserved and a POS sale of 1 is refused
        $o2 = $this->sales()->placeOnlineOrder($this->onlineRequest($c2, [new SaleLineInput($unit, 2)], key: 'inv-res-3'));
        $this->assertSame(0, $this->stock($unit)->available_quantity);
        try {
            $this->sales()->placePosOrder($this->posRequest($this->walkIn(), [new SaleLineInput($unit, 1)], [$this->pay('CASH', '100000')]));
            $this->fail('Reserved units must not be sold at the counter');
        } catch (BusinessException $e) {
            $this->assertSame('sales.insufficient_stock', $e->errorCode());
        }

        // cancelling order 1 releases exactly its 5 units and nothing else
        $this->sales()->cancelOrder($o1->id, 'Khách hủy', AuditLogger::ACTOR_ADMIN, $this->admin->id, $this->admin->name);
        $this->assertSame(['R-A' => ['on_hand' => 3, 'reserved' => 0, 'cost' => 180000], 'R-B' => ['on_hand' => 4, 'reserved' => 2, 'cost' => 248000]], $this->balances($unit));
        $byStatus = InventoryReservation::query()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status')->map(fn ($c): int => (int) $c)->all();
        ksort($byStatus);
        $this->assertSame(['ACTIVE' => 1, 'RELEASED' => 2], $byStatus);
        $this->assertSame(5, $this->stock($unit)->available_quantity);
        $this->assertSame(OrderInventoryStatus::RELEASED, Order::query()->findOrFail($o1->id)->inventory_status);

        // shipping order 2 converts its reservation into an issue (reserved -> consumed), FEFO batch R-B (R-A untouched, still free)
        foreach ([OrderStatus::CONFIRMED, OrderStatus::SHIPPING] as $status) {
            $this->sales()->transitionOrder($o2->id, $status, $this->admin->id, $this->admin->name);
        }
        $this->assertSame(['R-A' => ['on_hand' => 3, 'reserved' => 0, 'cost' => 180000], 'R-B' => ['on_hand' => 2, 'reserved' => 0, 'cost' => 124000]], $this->balances($unit));
        $this->assertSame('124000.00', Order::query()->findOrFail($o2->id)->cost_total);

        $this->assertReconciles();
    }

    public function test_cancelling_an_issued_order_returns_each_piece_to_its_original_batch_at_its_original_cost(): void
    {
        ['can' => $can] = $this->beerProduct('INV-RET', 25000, 560000);
        $this->receive([
            ['variant_unit_id' => $can, 'quantity' => 4, 'unit_cost' => 21001, 'batch_code' => 'RT-1', 'expires_on' => $this->day(20)],
            ['variant_unit_id' => $can, 'quantity' => 10, 'unit_cost' => 20000, 'batch_code' => 'RT-2', 'expires_on' => $this->day(80)],
        ]);
        $before = $this->balances($can);
        $this->assertSame(['RT-1' => ['on_hand' => 4, 'reserved' => 0, 'cost' => 84004], 'RT-2' => ['on_hand' => 10, 'reserved' => 0, 'cost' => 200000]], $before);

        $customer = $this->customer('Khách trả hàng');
        $order = $this->sales()->placeOnlineOrder($this->onlineRequest($customer, [new SaleLineInput($can, 6)], key: 'inv-ret-1'));
        $this->sales()->transitionOrder($order->id, OrderStatus::SHIPPING, $this->admin->id, $this->admin->name);

        // 4 from RT-1 (all of it: 84,004) + 2 from RT-2 (2 x 20,000)
        $this->assertSame(['RT-1' => ['on_hand' => 0, 'reserved' => 0, 'cost' => 0], 'RT-2' => ['on_hand' => 8, 'reserved' => 0, 'cost' => 160000]], $this->balances($can));
        $this->assertSame('124004.00', Order::query()->findOrFail($order->id)->cost_total);

        // customer refuses delivery -> back into the very same batches with the very same cost
        $this->sales()->cancelOrder($order->id, 'Khách từ chối nhận', AuditLogger::ACTOR_ADMIN, $this->admin->id, $this->admin->name);
        $this->assertSame($before, $this->balances($can));
        $this->assertSame(OrderInventoryStatus::RETURNED, Order::query()->findOrFail($order->id)->inventory_status);
        $this->assertSame(14, $this->stock($can)->on_hand_quantity);
        $this->assertSame(284004, (int) round((float) $this->stock($can)->total_cost));
        $this->assertSame(2, InventoryTransaction::query()->where('type', 'RETURN_IN')->count());

        // a cancelled order cannot be cancelled or shipped again, so nothing is returned twice
        foreach ([fn () => $this->sales()->cancelOrder($order->id, 'Lần 2', AuditLogger::ACTOR_ADMIN, $this->admin->id, $this->admin->name), fn () => $this->sales()->transitionOrder($order->id, OrderStatus::SHIPPING, $this->admin->id, $this->admin->name)] as $again) {
            try {
                $again();
                $this->fail('Terminal order must not move again');
            } catch (BusinessException $e) {
                $this->assertSame('order.terminal_status', $e->errorCode());
            }
        }
        $this->assertSame($before, $this->balances($can));
        $this->assertReconciles();
    }

    public function test_stock_adjustments_cannot_go_below_reserved_or_below_zero_and_post_only_once(): void
    {
        $unit = $this->simpleProduct('INV-ADJ', 80000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 10, 'unit_cost' => 30000, 'batch_code' => 'ADJ-1', 'expires_on' => $this->day(90)]]);
        $batchId = InventoryBatchBalance::query()->where('product_variant_unit_id', $unit)->sole()->inventory_batch_id;
        $adjustments = app(StockAdjustmentPort::class);
        $customer = $this->customer('Khách giữ hàng');
        $this->sales()->placeOnlineOrder($this->onlineRequest($customer, [new SaleLineInput($unit, 4)], key: 'inv-adj-1')); // reserves 4

        $draft = fn (int $change) => $adjustments->createDraft(StockAdjustmentType::DAMAGE, 'Kiểm kho QA', [['variant_unit_id' => $unit, 'batch_id' => $batchId, 'quantity_change' => $change]], actorAdminId: $this->admin->id);

        // -7 would leave 3 on hand but 4 are reserved; -11 would be negative: both refused, nothing changes
        foreach ([-7, -11] as $change) {
            $d = $draft($change);
            try {
                $adjustments->post($d->id, $this->admin->id, $this->admin->name);
                $this->fail("Adjustment {$change} must be refused");
            } catch (BusinessException $e) {
                $this->assertSame('inventory.adjustment_below_reserved', $e->errorCode());
            }
        }
        $this->assertSame(['ADJ-1' => ['on_hand' => 10, 'reserved' => 4, 'cost' => 300000]], $this->balances($unit));

        // -6 (exactly down to the reserved quantity) is allowed and costs 6 x 30,000
        $ok = $adjustments->post($draft(-6)->id, $this->admin->id, $this->admin->name);
        $this->assertSame(-180000, $ok->totalCostImpact->amount());
        $this->assertSame(['ADJ-1' => ['on_hand' => 4, 'reserved' => 4, 'cost' => 120000]], $this->balances($unit));

        // posting the same document again must not move stock again
        try {
            $adjustments->post($ok->id, $this->admin->id, $this->admin->name);
            $this->fail('Second post must be refused');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.adjustment_not_draft', $e->errorCode());
        }
        $this->assertSame(['ADJ-1' => ['on_hand' => 4, 'reserved' => 4, 'cost' => 120000]], $this->balances($unit));

        // a cancelled draft can never be posted
        $cancelled = $draft(-1);
        $adjustments->cancel($cancelled->id);
        try {
            $adjustments->post($cancelled->id, $this->admin->id, $this->admin->name);
            $this->fail('Cancelled draft must not post');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.adjustment_not_draft', $e->errorCode());
        }

        // a stock-take gain creates a new batch at the stated cost
        $gain = $adjustments->createDraft(StockAdjustmentType::STOCK_TAKE, 'Kiểm kho thừa', [['variant_unit_id' => $unit, 'quantity_change' => 2, 'unit_cost' => 31000, 'new_batch_code' => 'ADJ-GAIN', 'new_expires_on' => $this->day(120)]], actorAdminId: $this->admin->id);
        $adjustments->post($gain->id, $this->admin->id, $this->admin->name);
        $this->assertSame(['ADJ-1' => ['on_hand' => 4, 'reserved' => 4, 'cost' => 120000], 'ADJ-GAIN' => ['on_hand' => 2, 'reserved' => 0, 'cost' => 62000]], $this->balances($unit));

        $this->assertReconciles();
    }

    public function test_database_constraints_refuse_negative_and_over_reserved_stock(): void
    {
        $unit = $this->simpleProduct('INV-DB', 80000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 5, 'unit_cost' => 10000, 'batch_code' => 'DB-1', 'expires_on' => $this->day(90)]]);
        $balanceId = InventoryBatchBalance::query()->where('product_variant_unit_id', $unit)->sole()->id;

        $attempts = [
            'reserved above on hand' => "UPDATE inventory_batch_balances SET reserved_quantity = 6 WHERE id = {$balanceId}",
            'negative on hand' => "UPDATE inventory_batch_balances SET on_hand_quantity = on_hand_quantity - 6 WHERE id = {$balanceId}",
            'negative cost' => "UPDATE inventory_batch_balances SET total_cost = -1 WHERE id = {$balanceId}",
            'zero stock with value' => "UPDATE inventory_batch_balances SET on_hand_quantity = 0, reserved_quantity = 0 WHERE id = {$balanceId}",
            'unit stock reserved above on hand' => "UPDATE inventory_stocks SET reserved_quantity = 6 WHERE product_variant_unit_id = {$unit}",
            'unit stock negative' => "UPDATE inventory_stocks SET on_hand_quantity = on_hand_quantity - 6 WHERE product_variant_unit_id = {$unit}",
            'zero reservation' => "INSERT INTO inventory_reservations (reference_type, reference_id, product_variant_id, product_variant_unit_id, inventory_batch_id, inventory_batch_balance_id, quantity, status, created_at, updated_at) SELECT 'X', 1, product_variant_id, product_variant_unit_id, inventory_batch_id, id, 0, 'ACTIVE', NOW(), NOW() FROM inventory_batch_balances WHERE id = {$balanceId}",
        ];

        foreach ($attempts as $label => $sql) {
            try {
                DB::statement($sql);
                $this->fail("The database accepted: {$label}");
            } catch (QueryException $e) {
                $this->assertNotSame('', $e->getMessage(), $label);
            }
        }

        // nothing changed
        $this->assertSame(['DB-1' => ['on_hand' => 5, 'reserved' => 0, 'cost' => 50000]], $this->balances($unit));
        $this->assertReconciles();
    }

    public function test_duplicate_processing_with_the_same_idempotency_key_creates_nothing_twice(): void
    {
        $unit = $this->simpleProduct('INV-DUP', 100000);
        $this->receive([
            ['variant_unit_id' => $unit, 'quantity' => 2, 'unit_cost' => 60000, 'batch_code' => 'D-A', 'expires_on' => $this->day(20)],
            ['variant_unit_id' => $unit, 'quantity' => 20, 'unit_cost' => 61000, 'batch_code' => 'D-B', 'expires_on' => $this->day(60)],
        ]);
        $customer = $this->customer('Khách bấm hai lần', credit: true);

        // --- online checkout submitted twice (3 units span two batches -> two reservation rows)
        $online = $this->onlineRequest($customer, [new SaleLineInput($unit, 3)], key: 'dup-online');
        $a = $this->sales()->placeOnlineOrder($online);
        $b = $this->sales()->placeOnlineOrder($online);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Order::query()->where('idempotency_key', 'dup-online')->count());
        $this->assertSame(2, InventoryReservation::query()->count());
        $this->assertSame(3, $this->stock($unit)->reserved_quantity);

        // --- POS checkout submitted twice: one order, one set of payments, stock issued once
        $pos = $this->posRequest($customer, [new SaleLineInput($unit, 2)], [$this->pay('CASH', '50000')], key: 'dup-pos');
        $p1 = $this->sales()->placePosOrder($pos);
        $p2 = $this->sales()->placePosOrder($pos);
        $this->assertSame($p1->id, $p2->id);
        $this->assertSame(1, DB::table('payments')->where('order_id', $p1->id)->count());
        $this->assertSame(1, DB::table('customer_debts')->where('order_id', $p1->id)->count());
        $this->assertSame(22 - 2, $this->stock($unit)->on_hand_quantity);
        $this->assertSame('150000.00', app(CreditLedger::class)->findAccountByCustomer($customer)?->balance);

        // --- the same order payment key twice
        $payments = app(PaymentProcessor::class);
        $first = $payments->recordOrderPayment($a->id, 'CASH', '100000', idempotencyKey: 'dup-pay', actorAdminId: $this->admin->id);
        $second = $payments->recordOrderPayment($a->id, 'CASH', '100000', idempotencyKey: 'dup-pay', actorAdminId: $this->admin->id);
        $this->assertSame($first->id, $second->id);
        $this->assertSame('100000.00', Order::query()->findOrFail($a->id)->paid_amount);

        // --- reservation helper replayed with its key returns every piece and reserves nothing more
        $allocator = app(StockAllocator::class);
        $reserved = $allocator->reserve('QA_REF', 77, [['variant_unit_id' => $unit, 'quantity' => 5]], 'dup-reserve', $this->admin->id);
        $reservedAgain = $allocator->reserve('QA_REF', 77, [['variant_unit_id' => $unit, 'quantity' => 5]], 'dup-reserve', $this->admin->id);
        $this->assertSame(array_sum(array_map(fn ($p): int => $p->quantity, $reserved)), array_sum(array_map(fn ($p): int => $p->quantity, $reservedAgain)));
        $this->assertSame(8, $this->stock($unit)->reserved_quantity);

        $this->assertReconciles();
    }

    public function test_repaying_the_same_idempotency_key_twice_reduces_the_debt_only_once(): void
    {
        $unit = $this->simpleProduct('INV-REPAY', 100000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 10, 'unit_cost' => 60000, 'batch_code' => 'RP', 'expires_on' => $this->day(90)]]);
        $customer = $this->customer('Khách thu nợ hai lần', credit: true);
        $credit = app(CreditLedger::class);
        $this->sales()->placePosOrder($this->posRequest($customer, [new SaleLineInput($unit, 3)], [], key: 'rp-1', method: 'CREDIT')); // owes 300,000

        $one = $credit->recordRepayment($customer, 'CASH', '100000', idempotencyKey: 'rp-key', actorAdminId: $this->admin->id, actorName: $this->admin->name);
        $two = $credit->recordRepayment($customer, 'CASH', '100000', idempotencyKey: 'rp-key', actorAdminId: $this->admin->id, actorName: $this->admin->name);

        $this->assertSame($one->id, $two->id, 'a replayed repayment must return the first result');
        $this->assertSame('200000.00', $credit->findAccountByCustomer($customer)?->balance); // 300,000 - 100,000 once
        $this->assertSame(1, DB::table('payments')->where('purpose', 'DEBT_REPAYMENT')->count());
        $this->assertSame(1, DB::table('credit_transactions')->where('type', 'CREDIT')->count());
        $this->assertReconciles();
    }

    public function test_overlong_idempotency_keys_are_rejected_cleanly_or_work(): void
    {
        $unit = $this->simpleProduct('INV-KEY', 100000);
        $this->receive([['variant_unit_id' => $unit, 'quantity' => 10, 'unit_cost' => 60000, 'batch_code' => 'K1', 'expires_on' => $this->day(90)]]);
        $customer = $this->customer('Khách khóa dài');
        $key = str_repeat('k', 64); // the checkout forms accept up to 64 characters

        $order = $this->sales()->placeOnlineOrder($this->onlineRequest($customer, [new SaleLineInput($unit, 1)], key: $key));
        $this->assertSame($key, Order::query()->findOrFail($order->id)->idempotency_key);
        $pos = $this->sales()->placePosOrder($this->posRequest($this->walkIn(), [new SaleLineInput($unit, 1)], [$this->pay('CASH', '100000')], key: str_repeat('p', 64)));
        $this->assertSame(1, DB::table('payments')->where('order_id', $pos->id)->count());
        $this->assertReconciles();
    }
}
