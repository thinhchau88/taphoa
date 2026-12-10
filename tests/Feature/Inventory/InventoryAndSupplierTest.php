<?php

namespace Tests\Feature\Inventory;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Inventory\Contracts\StockAdjustmentPort;
use App\Modules\Inventory\Contracts\StockAllocator;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Inventory\Enums\StockAdjustmentStatus;
use App\Modules\Inventory\Enums\StockAdjustmentType;
use App\Modules\Inventory\Models\InventoryBatchBalance;
use App\Modules\Inventory\Models\InventoryTransaction;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Supplier\Contracts\PurchaseOrderPort;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Modules\Supplier\Enums\PurchaseOrderStatus;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryAndSupplierTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    private function createProductUnit(string $sku = 'SP-INV-01'): int
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);

        $cat = $categories->create(['name' => 'Đồ hộp'], $admin->id, $admin->name);
        $product = $products->createProduct([
            'name' => 'Cá hộp Ba Cô Gái',
            'category_id' => $cat->id,
            'product_type' => 'SIMPLE',
            'sku' => $sku,
            'status' => 'ACTIVE',
        ], $admin->id, $admin->name);

        return (int) $product->defaultVariant()?->basisUnit()?->id;
    }

    public function test_purchase_order_receiving_creates_batches_cost_history_and_transactions(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $unitId = $this->createProductUnit('CA-001');

        /** @var SupplierDirectory $suppliers */
        $suppliers = app(SupplierDirectory::class);
        $supplier = $suppliers->create([
            'name' => 'Công ty Thực phẩm A',
            'contact_name' => 'Anh Minh',
            'phone' => '0903334455',
        ], $admin->id, $admin->name);

        /** @var WarehouseDirectory $warehouses */
        $warehouses = app(WarehouseDirectory::class);
        /** @var PurchaseOrderPort $pos */
        $pos = app(PurchaseOrderPort::class);

        $po = $pos->create(
            supplierId: $supplier->id,
            warehouseId: $warehouses->defaultWarehouseId(),
            items: [[
                'variant_unit_id' => $unitId,
                'quantity' => 10,
                'unit_cost' => 20000,
            ]],
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        $this->assertSame(PurchaseOrderStatus::ORDERED, $po->status);
        $this->assertSame(200000, $po->totalAmount->amount());

        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        // Partial receive: 6 out of 10
        $receipt = $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $unitId,
                'quantity' => 6,
                'unit_cost' => 20000,
                'batch_code' => 'LOT-A1',
                'expires_on' => now()->addMonths(6)->toDateString(),
                'purchase_order_item_id' => $po->items[0]->id,
            ]],
            supplierId: $supplier->id,
            purchaseOrderId: $po->id,
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        $poAfter = $pos->find($po->id);
        $this->assertSame(PurchaseOrderStatus::PARTIALLY_RECEIVED, $poAfter?->status);

        /** @var StockQuery $stockQuery */
        $stockQuery = app(StockQuery::class);
        $stock = $stockQuery->availability($unitId);
        $this->assertSame(6, $stock->onHandQuantity);
        $this->assertSame(6, $stock->availableQuantity);
        $this->assertSame(120000, $stock->totalCost->amount());

        $this->assertDatabaseHas('product_cost_histories', [
            'product_variant_unit_id' => $unitId,
            'source_id' => $receipt->id,
        ]);
    }

    public function test_fefo_prefers_earliest_valid_expiry_skips_expired_and_falls_back_to_no_expiry(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $unitId = $this->createProductUnit('FEFO-01');

        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        /** @var StockAllocator $allocator */
        $allocator = app(StockAllocator::class);
        /** @var StockQuery $stockQuery */
        $stockQuery = app(StockQuery::class);

        // Batch 1: EXPIRED yesterday (qty 5) - must NEVER be allocated
        $receipts->createAndPostReceipt([[
            'variant_unit_id' => $unitId,
            'quantity' => 5,
            'unit_cost' => 10000,
            'batch_code' => 'LOT-EXP',
            'expires_on' => now()->subDay()->toDateString(),
        ]], actorAdminId: $admin->id, actorName: $admin->name);

        // Batch 2: No expiry date (qty 4) - fallback after dated batches
        $receipts->createAndPostReceipt([[
            'variant_unit_id' => $unitId,
            'quantity' => 4,
            'unit_cost' => 11000,
            'batch_code' => 'LOT-NOEXP',
            'expires_on' => null,
        ]], actorAdminId: $admin->id, actorName: $admin->name);

        // Batch 3: Expires in 60 days (qty 3)
        $receipts->createAndPostReceipt([[
            'variant_unit_id' => $unitId,
            'quantity' => 3,
            'unit_cost' => 12000,
            'batch_code' => 'LOT-LATER',
            'expires_on' => now()->addDays(60)->toDateString(),
        ]], actorAdminId: $admin->id, actorName: $admin->name);

        // Batch 4: Expires in 15 days (qty 2) - earliest valid!
        $receipts->createAndPostReceipt([[
            'variant_unit_id' => $unitId,
            'quantity' => 2,
            'unit_cost' => 13000,
            'batch_code' => 'LOT-SOON',
            'expires_on' => now()->addDays(15)->toDateString(),
        ]], actorAdminId: $admin->id, actorName: $admin->name);

        // Expiry alerts detect LOT-EXP (expired) and LOT-SOON (near expiry <= 30d)
        $alerts = $stockQuery->expiryAlerts(30);
        $this->assertCount(1, $alerts['expired']);
        $this->assertSame('LOT-EXP', $alerts['expired'][0]->batchCode);
        $this->assertCount(1, $alerts['near_expiry']);
        $this->assertSame('LOT-SOON', $alerts['near_expiry'][0]->batchCode);

        // Allocate & issue 7 units: must take 2 from LOT-SOON, 3 from LOT-LATER, 2 from LOT-NOEXP (total 7), skipping LOT-EXP!
        $pieces = $allocator->allocateAndIssue('TEST_ORDER', 1001, [[
            'variant_unit_id' => $unitId,
            'quantity' => 7,
        ]], $admin->id);

        $this->assertCount(3, $pieces);
        $this->assertSame(2, $pieces[0]->quantity); // LOT-SOON (26,000)
        $this->assertSame(3, $pieces[1]->quantity); // LOT-LATER (36,000)
        $this->assertSame(2, $pieces[2]->quantity); // LOT-NOEXP (22,000)

        $totalCostIssued = array_sum(array_map(fn ($p): int => $p->costAmount?->amount() ?? 0, $pieces));
        $this->assertSame(84000, $totalCostIssued);

        // Attempting to issue 3 more (only 2 left in LOT-NOEXP; 5 in LOT-EXP are unsellable) must fail!
        $this->expectException(BusinessException::class);
        $allocator->allocateAndIssue('TEST_ORDER', 1002, [[
            'variant_unit_id' => $unitId,
            'quantity' => 3,
        ]], $admin->id);
    }

    public function test_reservation_release_and_duplicate_guards_and_ledger_consistency(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $unitId = $this->createProductUnit('RES-01');

        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        /** @var StockAllocator $allocator */
        $allocator = app(StockAllocator::class);
        /** @var StockQuery $stockQuery */
        $stockQuery = app(StockQuery::class);

        $receipts->createAndPostReceipt([[
            'variant_unit_id' => $unitId,
            'quantity' => 10,
            'unit_cost' => 15000,
            'batch_code' => 'LOT-R1',
            'expires_on' => now()->addDays(45)->toDateString(),
        ]], actorAdminId: $admin->id, actorName: $admin->name);

        // Reserve 4 units with idempotency key
        $pieces = $allocator->reserve('ORDER', 500, [['variant_unit_id' => $unitId, 'quantity' => 4]], 'idem-res-500', $admin->id);
        $this->assertCount(1, $pieces);

        $stock = $stockQuery->availability($unitId);
        $this->assertSame(10, $stock->onHandQuantity);
        $this->assertSame(4, $stock->reservedQuantity);
        $this->assertSame(6, $stock->availableQuantity);

        // Duplicate reserve with same idempotency key replays without double-reserving
        $replay = $allocator->reserve('ORDER', 500, [['variant_unit_id' => $unitId, 'quantity' => 4]], 'idem-res-500', $admin->id);
        $this->assertCount(1, $replay);
        $this->assertSame(4, $stockQuery->availability($unitId)->reservedQuantity);

        // Duplicate reserve for same reference without idempotency key is rejected
        try {
            $allocator->reserve('ORDER', 500, [['variant_unit_id' => $unitId, 'quantity' => 4]], null, $admin->id);
            $this->fail('Expected duplicate reservation exception.');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.duplicate_reservation', $e->errorCode());
        }

        // Release and verify idempotent second release
        $allocator->release('ORDER', 500, 'Khách hủy', $admin->id);
        $allocator->release('ORDER', 500, 'Khách hủy', $admin->id);

        $stockAfterRelease = $stockQuery->availability($unitId);
        $this->assertSame(10, $stockAfterRelease->onHandQuantity);
        $this->assertSame(0, $stockAfterRelease->reservedQuantity);
        $this->assertSame(10, $stockAfterRelease->availableQuantity);

        // Reserve again and issueReserved
        $allocator->reserve('ORDER', 501, [['variant_unit_id' => $unitId, 'quantity' => 3]], null, $admin->id);
        $issued = $allocator->issueReserved('ORDER', 501, $admin->id);
        $this->assertSame(45000, $issued[0]->costAmount?->amount());

        $stockFinal = $stockQuery->availability($unitId);
        $this->assertSame(7, $stockFinal->onHandQuantity);
        $this->assertSame(0, $stockFinal->reservedQuantity);
        $this->assertSame(105000, $stockFinal->totalCost->amount());

        // Ledger consistency invariant check
        $this->assertLedgerInvariants($unitId);
    }

    public function test_stock_adjustment_requires_confirmation_respects_reserved_and_writes_audit(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $unitId = $this->createProductUnit('ADJ-01');

        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        /** @var StockAllocator $allocator */
        $allocator = app(StockAllocator::class);
        /** @var StockAdjustmentPort $adjustments */
        $adjustments = app(StockAdjustmentPort::class);
        /** @var StockQuery $stockQuery */
        $stockQuery = app(StockQuery::class);

        $receipts->createAndPostReceipt([[
            'variant_unit_id' => $unitId,
            'quantity' => 10,
            'unit_cost' => 10000,
            'batch_code' => 'LOT-ADJ',
        ]], actorAdminId: $admin->id, actorName: $admin->name);

        $balances = $stockQuery->listBatchBalances($unitId);
        $batchId = $balances[0]->batchId;

        // Reserve 4 units -> cannot adjust down by 7 (leaves 3 < 4 reserved)
        $allocator->reserve('ORDER', 601, [['variant_unit_id' => $unitId, 'quantity' => 4]], null, $admin->id);

        $badDraft = $adjustments->createDraft(
            type: StockAdjustmentType::DAMAGE,
            reason: 'Hư hỏng khi vận chuyển',
            items: [['variant_unit_id' => $unitId, 'batch_id' => $batchId, 'quantity_change' => -7]],
            actorAdminId: $admin->id,
        );
        $this->assertSame(StockAdjustmentStatus::DRAFT, $badDraft->status);

        try {
            $adjustments->post($badDraft->id, $admin->id, $admin->name);
            $this->fail('Expected adjustment below reserved error.');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.adjustment_below_reserved', $e->errorCode());
        }

        // Valid adjustment of -2
        $goodDraft = $adjustments->createDraft(
            type: StockAdjustmentType::DAMAGE,
            reason: 'Vỡ 2 đơn vị khi kiểm kho',
            items: [['variant_unit_id' => $unitId, 'batch_id' => $batchId, 'quantity_change' => -2]],
            actorAdminId: $admin->id,
        );

        $posted = $adjustments->post($goodDraft->id, $admin->id, $admin->name);
        $this->assertSame(StockAdjustmentStatus::POSTED, $posted->status);
        $this->assertSame(-20000, $posted->totalCostImpact->amount());

        $this->assertDatabaseHas('audit_logs', [
            'module' => 'Inventory',
            'action' => 'stock_adjustment.posted',
            'auditable_id' => $posted->id,
        ]);

        $this->assertLedgerInvariants($unitId);
    }

    private function assertLedgerInvariants(int $unitId): void
    {
        $balances = InventoryBatchBalance::query()->where('product_variant_unit_id', $unitId)->get();

        foreach ($balances as $balance) {
            $txs = InventoryTransaction::query()->where('inventory_batch_balance_id', $balance->id)->get();
            $sumOnHand = (int) $txs->sum('on_hand_change');
            $sumReserved = (int) $txs->sum('reserved_change');
            $sumCost = array_reduce(
                $txs->all(),
                fn (Money $carry, InventoryTransaction $tx): Money => $carry->add(Money::fromDecimal($tx->cost_change)),
                Money::zero(),
            );

            $this->assertSame($balance->on_hand_quantity, $sumOnHand);
            $this->assertSame($balance->reserved_quantity, $sumReserved);
            $this->assertSame(Money::fromDecimal($balance->total_cost)->amount(), $sumCost->amount());
        }
    }
}
