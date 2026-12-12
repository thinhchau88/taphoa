<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Inventory\Contracts\StockConversionPort;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Inventory\Enums\BatchStatus;
use App\Modules\Inventory\Enums\InventoryTransactionType;
use App\Modules\Inventory\Events\StockConverted;
use App\Modules\Inventory\Models\InventoryBatch;
use App\Modules\Inventory\Models\InventoryBatchBalance;
use App\Modules\Inventory\Models\InventoryTransaction;
use App\Modules\Inventory\Models\StockConversion;
use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Models\Unit;
use App\Modules\Role\Models\Role;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\DTOs\SaleLineInput;
use App\Modules\Sales\DTOs\SalePaymentInput;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Shared\Exceptions\BusinessException;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Qa\Support\Reconciler;
use Tests\TestCase;

class StockConversionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    /**
     * @return array{admin: Admin, supplierId: int, productId: int, variantId: int, canId: int, pack6Id: int, cartonId: int}
     */
    private function seedBeerWithUnits(string $sku = 'SC2-TIGER'): array
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var SupplierDirectory $suppliers */
        $suppliers = app(SupplierDirectory::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var PriceListDirectory $priceLists */
        $priceLists = app(PriceListDirectory::class);

        $cat = $categories->create(['name' => 'Bia '.$sku], $admin->id, $admin->name);
        $supplier = $suppliers->create(['name' => 'NCC '.$sku, 'phone' => '0908111222'], $admin->id, $admin->name);

        $lon = Unit::query()->where('code', 'LON')->sole();
        $loc = Unit::query()->where('code', 'LOC')->sole();
        $thung = Unit::query()->where('code', 'THUNG24')->sole();

        $product = $products->createProduct([
            'name' => 'Bia Tiger '.$sku,
            'category_id' => $cat->id,
            'product_type' => 'SIMPLE',
            'sku' => $sku,
            'unit_id' => $lon->id,
            'status' => 'ACTIVE',
        ], $admin->id, $admin->name);

        $variantId = $product->variants[0]->id;
        $canId = $product->variants[0]->units[0]->id;

        $pack6Id = $products->addVariantUnit($variantId, [
            'product_id' => $product->id,
            'unit_id' => $loc->id,
            'conversion_factor' => 6,
            'sku' => $sku.'-LOC6',
        ], $admin->id, $admin->name)->id;

        $cartonId = $products->addVariantUnit($variantId, [
            'product_id' => $product->id,
            'unit_id' => $thung->id,
            'conversion_factor' => 24,
            'sku' => $sku.'-THUNG24',
        ], $admin->id, $admin->name)->id;

        $retail = PriceList::query()->where('code', 'RETAIL')->sole();
        $priceLists->setPrice($retail->id, $canId, 1, 25000, reason: 'Giá lon', actorAdminId: $admin->id, actorName: $admin->name);
        $priceLists->setPrice($retail->id, $pack6Id, 1, 145000, reason: 'Giá lốc', actorAdminId: $admin->id, actorName: $admin->name);
        $priceLists->setPrice($retail->id, $cartonId, 1, 560000, reason: 'Giá thùng', actorAdminId: $admin->id, actorName: $admin->name);

        return [
            'admin' => $admin,
            'supplierId' => $supplier->id,
            'productId' => $product->id,
            'variantId' => $variantId,
            'canId' => $canId,
            'pack6Id' => $pack6Id,
            'cartonId' => $cartonId,
        ];
    }

    public function test_split_merge_fefo_options_exact_cost_preservation_and_admin_ui_workflow(): void
    {
        $ctx = $this->seedBeerWithUnits('SC2-FLOW');
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        /** @var StockConversionPort $conversions */
        $conversions = app(StockConversionPort::class);
        /** @var StockQuery $stockQuery */
        $stockQuery = app(StockQuery::class);
        /** @var SaleCheckout $sales */
        $sales = app(SaleCheckout::class);

        // Receive 2 batches: B2 expires later, B1 expires earlier -> FEFO must recommend B1 first.
        // Receive 1 carton at 500,000 (not evenly divisible by 24!) into B1, and 2 cartons into B2.
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $ctx['cartonId'],
                'quantity' => 2,
                'unit_cost' => 480000,
                'batch_code' => 'B2-LATER',
                'expires_on' => now()->addMonths(10)->toDateString(),
            ]],
            supplierId: $ctx['supplierId'],
            actorAdminId: $ctx['admin']->id,
            actorName: $ctx['admin']->name,
        );

        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $ctx['cartonId'],
                'quantity' => 1,
                'unit_cost' => 500000,
                'batch_code' => 'B1-EARLIER',
                'expires_on' => now()->addMonths(3)->toDateString(),
            ]],
            supplierId: $ctx['supplierId'],
            actorAdminId: $ctx['admin']->id,
            actorName: $ctx['admin']->name,
        );

        $b1 = InventoryBatch::query()->where('batch_code', 'B1-EARLIER')->sole();

        // Admin index & create pages work; AJAX options return B1 as FEFO recommended first
        $this->actingAs($ctx['admin'], 'admin')
            ->get(route('admin.stock-conversions.index'))
            ->assertOk()
            ->assertSee('Chuyển đổi đơn vị tồn kho');

        $this->actingAs($ctx['admin'], 'admin')
            ->get(route('admin.stock-conversions.create'))
            ->assertOk()
            ->assertSee('Bia Tiger SC2-FLOW');

        $optResp = $this->actingAs($ctx['admin'], 'admin')
            ->getJson(route('admin.stock-conversions.options', [
                'variant_id' => $ctx['variantId'],
                'source_unit_id' => $ctx['cartonId'],
            ]))
            ->assertOk();

        $batches = $optResp->json('data.batches');
        $this->assertCount(2, $batches);
        $this->assertSame('B1-EARLIER', $batches[0]['batch_code']);
        $this->assertTrue($batches[0]['is_fefo_recommended']);
        $this->assertSame('B2-LATER', $batches[1]['batch_code']);
        $this->assertFalse($batches[1]['is_fefo_recommended']);

        // Split 1 CARTON (500,000đ) -> 24 CAN via Admin HTTP POST with idempotency key
        Event::fake([StockConverted::class]);

        $this->actingAs($ctx['admin'], 'admin')
            ->post(route('admin.stock-conversions.store'), [
                'batch_id' => $b1->id,
                'source_variant_unit_id' => $ctx['cartonId'],
                'target_variant_unit_id' => $ctx['canId'],
                'source_quantity' => 1,
                'reason' => 'Mở thùng bán lẻ trên kệ',
                'idempotency_key' => 'sc2-split-key-001',
            ])
            ->assertRedirect();

        Event::assertDispatched(StockConverted::class, fn (StockConverted $e): bool => ! $e->isReversal);

        // Repeat submit with same idempotency_key returns existing document without converting twice
        $repeat = $conversions->convert(
            lines: [[
                'batch_id' => $b1->id,
                'source_variant_unit_id' => $ctx['cartonId'],
                'target_variant_unit_id' => $ctx['canId'],
                'source_quantity' => 1,
            ]],
            reason: 'Mở thùng bán lẻ trên kệ',
            actorAdminId: $ctx['admin']->id,
            actorName: $ctx['admin']->name,
            idempotencyKey: 'sc2-split-key-001',
        );
        $this->assertSame(1, StockConversion::query()->count());
        $this->assertSame('500000.00', $repeat->totalCostMoved);

        // Source balance in B1 is now 0 cartons / 0.00 cost; target balance is 24 cans / exact 500,000.00 cost
        $b1Carton = InventoryBatchBalance::query()->where('inventory_batch_id', $b1->id)->where('product_variant_unit_id', $ctx['cartonId'])->sole();
        $b1Can = InventoryBatchBalance::query()->where('inventory_batch_id', $b1->id)->where('product_variant_unit_id', $ctx['canId'])->sole();
        $this->assertSame(0, $b1Carton->on_hand_quantity);
        $this->assertSame('0.00', $b1Carton->total_cost);
        $this->assertSame(24, $b1Can->on_hand_quantity);
        $this->assertSame('500000.00', $b1Can->total_cost);

        // Detail page renders cleanly and shows Reversal form
        $this->actingAs($ctx['admin'], 'admin')
            ->get(route('admin.stock-conversions.show', $repeat->id))
            ->assertOk()
            ->assertSee($repeat->code)
            ->assertSee('Hủy ngược phiếu chuyển đổi');

        // Merge test: combine 6 cans -> 1 pack6 inside B1, then split 1 pack6 -> 6 cans back
        $merge = $conversions->convert(
            lines: [[
                'batch_id' => $b1->id,
                'source_variant_unit_id' => $ctx['canId'],
                'target_variant_unit_id' => $ctx['pack6Id'],
                'source_quantity' => 6,
            ]],
            reason: 'Đóng lốc 6 trưng bày',
            actorAdminId: $ctx['admin']->id,
            actorName: $ctx['admin']->name,
        );
        $this->assertSame(1, $merge->items[0]->targetQuantity);
        $this->assertSame(6, $merge->items[0]->basisQuantity);
        $this->assertSame('125000.00', $merge->totalCostMoved);

        // Split 1 pack6 back into 6 cans -> 24 cans at exact 500,000.00
        $conversions->convert(
            lines: [[
                'batch_id' => $b1->id,
                'source_variant_unit_id' => $ctx['pack6Id'],
                'target_variant_unit_id' => $ctx['canId'],
                'source_quantity' => 1,
            ]],
            reason: 'Tách lốc lại thành lon',
            actorAdminId: $ctx['admin']->id,
            actorName: $ctx['admin']->name,
        );
        $this->assertSame(24, $stockQuery->sellableAvailability($ctx['canId']));

        // Sell all 24 cans across 4 POS sales (1 + 5 + 10 + 8 = 24) and verify total COGS = EXACT 500,000.00 VND
        $walkInId = (int) DB::table('customers')->where('is_walk_in', true)->value('id');
        $totalCogs = 0.0;
        foreach ([1, 5, 10, 8] as $idx => $qty) {
            $order = $sales->placePosOrder(new PlaceSaleRequest(
                channel: OrderChannel::POS,
                fulfilmentType: FulfilmentType::COUNTER,
                customerId: $walkInId,
                paymentMethodCode: 'CASH',
                lines: [new SaleLineInput($ctx['canId'], $qty)],
                payments: [new SalePaymentInput('CASH', (string) ($qty * 25000))],
                idempotencyKey: "sc2-sell-can-{$idx}",
                actorAdminId: $ctx['admin']->id,
                actorName: $ctx['admin']->name,
            ));
            $totalCogs += (float) $order->costTotal;
        }

        $this->assertSame(500000.0, $totalCogs, 'Total COGS across all 24 cans must equal exact carton cost (500,000 VND)');
        $this->assertSame(0, $stockQuery->sellableAvailability($ctx['canId']));
        $this->assertSame([], Reconciler::violations(), 'Reconciler must report 0 violations');
    }

    public function test_validation_guards_reserved_blocked_expired_inactive_and_composite_fk_integrity(): void
    {
        $ctx = $this->seedBeerWithUnits('SC2-GUARD');
        $other = $this->seedBeerWithUnits('SC2-OTHER');

        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        /** @var StockConversionPort $conversions */
        $conversions = app(StockConversionPort::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var SaleCheckout $sales */
        $sales = app(SaleCheckout::class);

        $receipts->createAndPostReceipt(
            items: [
                [
                    'variant_unit_id' => $ctx['cartonId'],
                    'quantity' => 2,
                    'unit_cost' => 480000,
                    'batch_code' => 'B-ACTIVE',
                    'expires_on' => now()->addMonths(6)->toDateString(),
                ],
                [
                    'variant_unit_id' => $ctx['canId'],
                    'quantity' => 23,
                    'unit_cost' => 20000,
                    'batch_code' => 'B-ACTIVE',
                    'expires_on' => now()->addMonths(6)->toDateString(),
                ],
                [
                    'variant_unit_id' => $ctx['cartonId'],
                    'quantity' => 1,
                    'unit_cost' => 480000,
                    'batch_code' => 'B-BLOCKED',
                    'expires_on' => now()->addMonths(6)->toDateString(),
                ],
                [
                    'variant_unit_id' => $ctx['cartonId'],
                    'quantity' => 1,
                    'unit_cost' => 480000,
                    'batch_code' => 'B-EXPIRED',
                    'expires_on' => now()->addDays(1)->toDateString(),
                ],
            ],
            supplierId: $ctx['supplierId'],
            actorAdminId: $ctx['admin']->id,
            actorName: $ctx['admin']->name,
        );

        $bActive = InventoryBatch::query()->where('batch_code', 'B-ACTIVE')->sole();
        $bBlocked = InventoryBatch::query()->where('batch_code', 'B-BLOCKED')->sole();
        $bExpired = InventoryBatch::query()->where('batch_code', 'B-EXPIRED')->sole();

        $bBlocked->update(['status' => BatchStatus::BLOCKED]);
        $bExpired->update(['expires_on' => now()->subDay()->toDateString()]);

        // 1. Non-divisible quantity (23 cans -> carton x24) rejected
        try {
            $conversions->convert(
                lines: [['batch_id' => $bActive->id, 'source_variant_unit_id' => $ctx['canId'], 'target_variant_unit_id' => $ctx['cartonId'], 'source_quantity' => 23]],
                reason: 'Test không chia hết',
                actorAdminId: $ctx['admin']->id,
                actorName: $ctx['admin']->name,
            );
            $this->fail('Expected non-divisible rejection.');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.conversion_not_divisible', $e->errorCode());
        }

        // 2. Blocked batch rejected
        try {
            $conversions->convert(
                lines: [['batch_id' => $bBlocked->id, 'source_variant_unit_id' => $ctx['cartonId'], 'target_variant_unit_id' => $ctx['canId'], 'source_quantity' => 1]],
                reason: 'Test lô bị khóa',
                actorAdminId: $ctx['admin']->id,
                actorName: $ctx['admin']->name,
            );
            $this->fail('Expected blocked batch rejection.');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.batch_not_active', $e->errorCode());
        }

        // 3. Expired batch rejected
        try {
            $conversions->convert(
                lines: [['batch_id' => $bExpired->id, 'source_variant_unit_id' => $ctx['cartonId'], 'target_variant_unit_id' => $ctx['canId'], 'source_quantity' => 1]],
                reason: 'Test lô hết hạn',
                actorAdminId: $ctx['admin']->id,
                actorName: $ctx['admin']->name,
            );
            $this->fail('Expected expired batch rejection.');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.batch_expired', $e->errorCode());
        }

        // 4. Cross-variant units rejected at service level
        try {
            $conversions->convert(
                lines: [['batch_id' => $bActive->id, 'source_variant_unit_id' => $ctx['cartonId'], 'target_variant_unit_id' => $other['canId'], 'source_quantity' => 1]],
                reason: 'Test khác biến thể',
                actorAdminId: $ctx['admin']->id,
                actorName: $ctx['admin']->name,
            );
            $this->fail('Expected variant mismatch rejection.');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.conversion_variant_mismatch', $e->errorCode());
        }

        // 5. Reserved stock cannot be converted: place an online order reserving 2 cartons on B-ACTIVE
        /** @var CustomerAccountService $customers */
        $customers = app(CustomerAccountService::class);
        $registeredCustomer = $customers->register(
            name: 'Khách đặt giữ hàng SC2',
            phone: '0901234999',
            email: 'sc2-reserve@taphoa.local',
            password: 'Secret@123456',
        );
        $sales->placeOnlineOrder(new PlaceSaleRequest(
            channel: OrderChannel::ONLINE,
            fulfilmentType: FulfilmentType::DELIVERY,
            customerId: $registeredCustomer->id,
            paymentMethodCode: 'COD',
            lines: [new SaleLineInput($ctx['cartonId'], 2)],
            deliveryRecipientName: 'Test Reserve',
            deliveryPhone: '0901234567',
            deliveryAddress: '123 Test',
            idempotencyKey: 'sc2-reserve-2-cartons',
        ));

        try {
            $conversions->convert(
                lines: [['batch_id' => $bActive->id, 'source_variant_unit_id' => $ctx['cartonId'], 'target_variant_unit_id' => $ctx['canId'], 'source_quantity' => 1]],
                reason: 'Test chuyển hàng đã giữ',
                actorAdminId: $ctx['admin']->id,
                actorName: $ctx['admin']->name,
            );
            $this->fail('Expected reserved-stock rejection.');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.insufficient_stock', $e->errorCode());
        }

        // 6. Deactivate pack6: target=inactive is REJECTED, but source=inactive is ALLOWED (draining old unit)
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $ctx['pack6Id'],
                'quantity' => 2,
                'unit_cost' => 120000,
                'batch_code' => 'B-ACTIVE',
                'expires_on' => now()->addMonths(6)->toDateString(),
            ]],
            supplierId: $ctx['supplierId'],
            actorAdminId: $ctx['admin']->id,
            actorName: $ctx['admin']->name,
        );

        $products->updateVariantUnit($ctx['productId'], $ctx['pack6Id'], ['is_active' => false], $ctx['admin']->id, $ctx['admin']->name);

        // Converting INTO inactive pack6 rejected
        try {
            $conversions->convert(
                lines: [['batch_id' => $bActive->id, 'source_variant_unit_id' => $ctx['canId'], 'target_variant_unit_id' => $ctx['pack6Id'], 'source_quantity' => 6]],
                reason: 'Test đích ngừng hoạt động',
                actorAdminId: $ctx['admin']->id,
                actorName: $ctx['admin']->name,
            );
            $this->fail('Expected inactive target rejection.');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.conversion_target_inactive', $e->errorCode());
        }

        // Draining FROM inactive pack6 -> active can IS allowed
        $drain = $conversions->convert(
            lines: [['batch_id' => $bActive->id, 'source_variant_unit_id' => $ctx['pack6Id'], 'target_variant_unit_id' => $ctx['canId'], 'source_quantity' => 2]],
            reason: 'Xả nốt tồn kho đơn vị lốc đã ngừng bán',
            actorAdminId: $ctx['admin']->id,
            actorName: $ctx['admin']->name,
        );
        $this->assertSame(12, $drain->items[0]->targetQuantity);

        // 7. DB-level composite FK rejects mismatched variant/unit directly
        $srcBalId = (int) InventoryBatchBalance::query()->where('inventory_batch_id', $bActive->id)->where('product_variant_unit_id', $ctx['canId'])->value('id');
        try {
            DB::table('stock_conversion_items')->insert([
                'stock_conversion_id' => $drain->id,
                'line_no' => 99,
                'product_variant_id' => $ctx['variantId'],
                'inventory_batch_id' => $bActive->id,
                'source_variant_unit_id' => $ctx['canId'],
                'source_unit_name' => 'Lon',
                'source_conversion_factor' => 1,
                'source_quantity' => 1,
                'target_variant_unit_id' => $other['canId'], // wrong variant!
                'target_unit_name' => 'Lon',
                'target_conversion_factor' => 1,
                'target_quantity' => 1,
                'basis_quantity' => 1,
                'cost_amount' => '1000.00',
                'source_balance_id' => $srcBalId,
                'target_balance_id' => $srcBalId,
                'created_at' => now(),
            ]);
            $this->fail('Expected DB composite FK violation.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $this->assertSame([], Reconciler::violations());
    }

    public function test_reversal_restores_exact_cost_blocks_double_reversal_and_blocks_after_subsequent_movement_and_enforces_rbac(): void
    {
        $ctx = $this->seedBeerWithUnits('SC2-REV');
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        /** @var StockConversionPort $conversions */
        $conversions = app(StockConversionPort::class);
        /** @var SaleCheckout $sales */
        $sales = app(SaleCheckout::class);

        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $ctx['cartonId'],
                'quantity' => 2,
                'unit_cost' => 500001, // odd cost to verify exact restoration
                'batch_code' => 'B-REV',
                'expires_on' => now()->addMonths(6)->toDateString(),
            ]],
            supplierId: $ctx['supplierId'],
            actorAdminId: $ctx['admin']->id,
            actorName: $ctx['admin']->name,
        );
        $batch = InventoryBatch::query()->where('batch_code', 'B-REV')->sole();

        // Convert 1 carton -> 24 cans
        $conv1 = $conversions->convert(
            lines: [['batch_id' => $batch->id, 'source_variant_unit_id' => $ctx['cartonId'], 'target_variant_unit_id' => $ctx['canId'], 'source_quantity' => 1]],
            reason: 'Tách nhầm thùng',
            actorAdminId: $ctx['admin']->id,
            actorName: $ctx['admin']->name,
        );
        $this->assertSame('500001.00', $conv1->totalCostMoved);
        $this->assertTrue($conv1->canReverse);

        // Cashier without inventory.convert gets 403 on all stock-conversions routes
        $cashierRole = Role::query()->where('code', 'cashier')->sole();
        $cashier = Admin::query()->create([
            'name' => 'Thu ngân SC2',
            'email' => 'cashier-sc2@taphoa.local',
            'phone' => '0911222333',
            'password' => Hash::make('Cashier@123456'),
            'status' => 'ACTIVE',
            'is_super_admin' => false,
        ]);
        DB::table('admin_roles')->insert([
            'admin_id' => $cashier->id,
            'role_id' => $cashierRole->id,
            'created_at' => now(),
        ]);

        $this->actingAs($cashier, 'admin')->get(route('admin.stock-conversions.index'))->assertForbidden();
        $this->actingAs($cashier, 'admin')->get(route('admin.stock-conversions.create'))->assertForbidden();
        $this->actingAs($cashier, 'admin')->get(route('admin.stock-conversions.show', $conv1->id))->assertForbidden();
        $this->actingAs($cashier, 'admin')->post(route('admin.stock-conversions.reverse', $conv1->id), ['reason' => 'Không có quyền'])->assertForbidden();

        // Admin reverses conv1 via HTTP POST
        $this->actingAs($ctx['admin'], 'admin')
            ->post(route('admin.stock-conversions.reverse', $conv1->id), [
                'reason' => 'Hủy do tách nhầm',
                'idempotency_key' => 'sc2-rev-key-1',
            ])
            ->assertRedirect();

        $reversal = StockConversion::query()->where('reverses_conversion_id', $conv1->id)->sole();
        $this->assertSame('500001.00', $reversal->total_cost_moved);

        // Verify exact restoration of carton balance (2 cartons, 1,000,002.00 cost) & can balance (0 cans, 0.00 cost)
        $cartonBal = InventoryBatchBalance::query()->where('inventory_batch_id', $batch->id)->where('product_variant_unit_id', $ctx['cartonId'])->sole();
        $canBal = InventoryBatchBalance::query()->where('inventory_batch_id', $batch->id)->where('product_variant_unit_id', $ctx['canId'])->sole();
        $this->assertSame(2, $cartonBal->on_hand_quantity);
        $this->assertSame('1000002.00', $cartonBal->total_cost);
        $this->assertSame(0, $canBal->on_hand_quantity);
        $this->assertSame('0.00', $canBal->total_cost);

        // Double reversal blocked
        try {
            $conversions->reverse($conv1->id, 'Hủy lần 2', $ctx['admin']->id, $ctx['admin']->name);
            $this->fail('Expected already_reversed error.');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.conversion_already_reversed', $e->errorCode());
        }

        // Reversing a reversal document blocked
        try {
            $conversions->reverse($reversal->id, 'Hủy phiếu hủy', $ctx['admin']->id, $ctx['admin']->name);
            $this->fail('Expected cannot_reverse_reversal error.');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.conversion_cannot_reverse_reversal', $e->errorCode());
        }

        // Convert again, sell 1 can (subsequent movement on target balance) -> reversal must now be blocked
        $conv2 = $conversions->convert(
            lines: [['batch_id' => $batch->id, 'source_variant_unit_id' => $ctx['cartonId'], 'target_variant_unit_id' => $ctx['canId'], 'source_quantity' => 1]],
            reason: 'Tách thùng lần 2',
            actorAdminId: $ctx['admin']->id,
            actorName: $ctx['admin']->name,
        );
        $walkInId = (int) DB::table('customers')->where('is_walk_in', true)->value('id');
        $sales->placePosOrder(new PlaceSaleRequest(
            channel: OrderChannel::POS,
            fulfilmentType: FulfilmentType::COUNTER,
            customerId: $walkInId,
            paymentMethodCode: 'CASH',
            lines: [new SaleLineInput($ctx['canId'], 1)],
            payments: [new SalePaymentInput('CASH', '25000')],
            idempotencyKey: 'sc2-sell-after-conv2',
            actorAdminId: $ctx['admin']->id,
            actorName: $ctx['admin']->name,
        ));

        $conv2Reloaded = $conversions->findConversion($conv2->id);
        $this->assertNotNull($conv2Reloaded);
        $this->assertFalse($conv2Reloaded->canReverse);

        try {
            $conversions->reverse($conv2->id, 'Thử hủy sau khi đã bán', $ctx['admin']->id, $ctx['admin']->name);
            $this->fail('Expected conversion_target_moved rejection.');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.conversion_target_moved', $e->errorCode());
        }

        // Confirm ledger has CONVERT_OUT and CONVERT_IN rows and Reconciler passes all 32 checks
        $this->assertGreaterThan(0, InventoryTransaction::query()->where('type', InventoryTransactionType::CONVERT_OUT->value)->count());
        $this->assertGreaterThan(0, InventoryTransaction::query()->where('type', InventoryTransactionType::CONVERT_IN->value)->count());
        $this->assertSame([], Reconciler::violations());
    }
}
