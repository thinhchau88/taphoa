<?php

declare(strict_types=1);

namespace Tests\Feature\POS;

use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Inventory\Contracts\StockAllocator;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Inventory\Models\InventoryBatch;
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
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Shared\Exceptions\BusinessException;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Qa\Support\Reconciler;
use Tests\TestCase;

class BatchSC3PosQuickConversionAndAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    /**
     * @return array{admin: Admin, manager: Admin, cashier: Admin, variantId: int, bottleId: int, cartonId: int, fefoBatchId: int}
     */
    private function seedPosMultiUnitScenario(): array
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();

        $manager = Admin::query()->create([
            'name' => 'Quản lý SC3',
            'email' => 'manager-sc3@taphoa.local',
            'phone' => '0912000111',
            'password' => 'Secret@123456',
            'is_super_admin' => false,
            'status' => AdminStatus::ACTIVE,
        ]);
        DB::table('admin_roles')->insert([
            'admin_id' => $manager->id,
            'role_id' => Role::query()->where('code', 'manager')->value('id'),
            'created_at' => now(),
        ]);

        $cashier = Admin::query()->create([
            'name' => 'Thu ngân SC3',
            'email' => 'cashier-sc3@taphoa.local',
            'phone' => '0912000222',
            'password' => 'Secret@123456',
            'is_super_admin' => false,
            'status' => AdminStatus::ACTIVE,
        ]);
        DB::table('admin_roles')->insert([
            'admin_id' => $cashier->id,
            'role_id' => Role::query()->where('code', 'cashier')->value('id'),
            'created_at' => now(),
        ]);

        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var SupplierDirectory $suppliers */
        $suppliers = app(SupplierDirectory::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var PriceListDirectory $priceLists */
        $priceLists = app(PriceListDirectory::class);
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);

        $cat = $categories->create(['name' => 'Nước giải khát SC3'], $admin->id, $admin->name);
        $supplier = $suppliers->create(['name' => 'NCC Giải khát SC3', 'phone' => '0907333444'], $admin->id, $admin->name);

        $chai = Unit::query()->where('code', 'CHAI')->sole();
        $thung = Unit::query()->where('code', 'THUNG24')->sole();

        $product = $products->createProduct([
            'name' => 'Trà xanh Không Độ SC3',
            'category_id' => $cat->id,
            'product_type' => 'SIMPLE',
            'sku' => 'SC3-TRAXANH',
            'unit_id' => $chai->id,
            'status' => 'ACTIVE',
        ], $admin->id, $admin->name);

        $variantId = $product->variants[0]->id;
        $bottleId = $product->variants[0]->units[0]->id;
        $cartonId = $products->addVariantUnit($variantId, [
            'product_id' => $product->id,
            'unit_id' => $thung->id,
            'conversion_factor' => 24,
            'sku' => 'SC3-TRAXANH-TH24',
        ], $admin->id, $admin->name)->id;

        $retail = PriceList::query()->where('code', 'RETAIL')->sole();
        $priceLists->setPrice($retail->id, $bottleId, 1, 12000, reason: 'Giá chai', actorAdminId: $admin->id, actorName: $admin->name);
        $priceLists->setPrice($retail->id, $cartonId, 1, 260000, reason: 'Giá thùng', actorAdminId: $admin->id, actorName: $admin->name);

        // Receive 2 cartons total across 2 batches (0 loose bottles in stock!)
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $cartonId,
                'quantity' => 1,
                'unit_cost' => 210000,
                'batch_code' => 'SC3-LATE',
                'expires_on' => now()->addMonths(9)->toDateString(),
            ]],
            supplierId: $supplier->id,
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $cartonId,
                'quantity' => 1,
                'unit_cost' => 204000,
                'batch_code' => 'SC3-FEFO',
                'expires_on' => now()->addMonths(2)->toDateString(),
            ]],
            supplierId: $supplier->id,
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        $fefoBatchId = (int) InventoryBatch::query()->where('batch_code', 'SC3-FEFO')->value('id');

        return [
            'admin' => $admin,
            'manager' => $manager,
            'cashier' => $cashier,
            'variantId' => $variantId,
            'bottleId' => $bottleId,
            'cartonId' => $cartonId,
            'fefoBatchId' => $fefoBatchId,
        ];
    }

    public function test_alternative_unit_shortage_alerts_report_other_units_with_zero_silent_conversion(): void
    {
        $ctx = $this->seedPosMultiUnitScenario();

        /** @var StockQuery $stockQuery */
        $stockQuery = app(StockQuery::class);
        /** @var StockAllocator $allocator */
        $allocator = app(StockAllocator::class);
        /** @var SaleCheckout $sales */
        $sales = app(SaleCheckout::class);
        /** @var CustomerAccountService $customers */
        $customers = app(CustomerAccountService::class);

        $this->assertSame(0, $stockQuery->sellableAvailability($ctx['bottleId']));
        $this->assertSame(2, $stockQuery->sellableAvailability($ctx['cartonId']));

        $alternatives = $stockQuery->alternativeUnitsAvailability($ctx['bottleId']);
        $this->assertCount(1, $alternatives);
        $this->assertSame($ctx['cartonId'], $alternatives[0]->variantUnitId);
        $this->assertSame('Thùng 24', $alternatives[0]->unitName);
        $this->assertSame(2, $alternatives[0]->sellableQuantity);

        // 1. Direct StockAllocator::allocateAndIssue reports alternative units & never converts silently
        try {
            $allocator->allocateAndIssue(
                referenceType: 'TEST_ORDER',
                referenceId: 999,
                lines: [['variant_unit_id' => $ctx['bottleId'], 'quantity' => 10]],
            );
            $this->fail('Expected insufficient_stock exception.');
        } catch (BusinessException $e) {
            $this->assertSame('inventory.insufficient_stock', $e->errorCode());
            $this->assertSame(
                'Không đủ tồn kho khả dụng cho đơn vị Chai (cần 10, còn 0). Cùng sản phẩm ở đơn vị khác: 2 Thùng 24.',
                $e->getMessage(),
            );
            $this->assertCount(1, $e->context()['alternative_units'] ?? []);
        }

        // 2. Online sale quote / order placement also reports alternative units & never touches carton stock
        $customer = $customers->register(
            name: 'Khách Online SC3',
            phone: '0903111222',
            email: 'online-sc3@taphoa.local',
            password: 'Secret@123456',
        );

        try {
            $sales->placeOnlineOrder(new PlaceSaleRequest(
                channel: OrderChannel::ONLINE,
                fulfilmentType: FulfilmentType::DELIVERY,
                customerId: $customer->id,
                paymentMethodCode: 'COD',
                lines: [new SaleLineInput($ctx['bottleId'], 5)],
                deliveryRecipientName: 'Khách Online SC3',
                deliveryPhone: '0903111222',
                deliveryAddress: '10 Nguyễn Huệ',
                idempotencyKey: 'sc3-online-no-silent-convert',
            ));
            $this->fail('Expected sales.insufficient_stock exception.');
        } catch (BusinessException $e) {
            $this->assertSame('sales.insufficient_stock', $e->errorCode());
            $this->assertStringContainsString('Cùng sản phẩm ở đơn vị khác: 2 Thùng 24.', $e->getMessage());
            $this->assertCount(1, $e->context()['alternative_units'] ?? []);
        }

        // Verify zero silent conversion occurred
        $this->assertSame(0, $stockQuery->sellableAvailability($ctx['bottleId']));
        $this->assertSame(2, $stockQuery->sellableAvailability($ctx['cartonId']));
        $this->assertSame([], Reconciler::violations());
    }

    public function test_pos_quick_conversion_shortcut_works_for_authorized_staff_and_refreshes_pos_stock(): void
    {
        $ctx = $this->seedPosMultiUnitScenario();

        // Manager (has pos.sell + inventory.convert) opens POS terminal and sees quick-convert UI
        $this->actingAs($ctx['manager'], 'admin')
            ->get(route('pos.index'))
            ->assertOk()
            ->assertSee('Chuyển đổi đơn vị ngay')
            ->assertSee('pos-convert-modal');

        // Attempt to add 5 Chai before converting -> 422 JSON with structured alternative_units
        $this->actingAs($ctx['manager'], 'admin')
            ->postJson(route('pos.cart.items.add'), [
                'variant_unit_id' => $ctx['bottleId'],
                'quantity' => 5,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'sales.insufficient_stock')
            ->assertJsonPath('errors.alternative_units.0.unit_name', 'Thùng 24')
            ->assertJsonPath('errors.alternative_units.0.sellable_quantity', 2);

        // Fetch POS conversion options -> pre-selects Thùng 24 and FEFO batch SC3-FEFO
        $optResp = $this->actingAs($ctx['manager'], 'admin')
            ->getJson(route('pos.stock-conversions.options', [
                'variant_id' => $ctx['variantId'],
                'target_unit_id' => $ctx['bottleId'],
            ]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.selected_source_unit_id', $ctx['cartonId'])
            ->assertJsonPath('data.batches.0.batch_id', $ctx['fefoBatchId'])
            ->assertJsonPath('data.batches.0.batch_code', 'SC3-FEFO')
            ->assertJsonPath('data.batches.0.is_fefo_recommended', true);

        $this->assertCount(2, $optResp->json('data.batches'));

        // Execute quick conversion on POS: 1 Thùng 24 -> 24 Chai
        $convResp = $this->actingAs($ctx['manager'], 'admin')
            ->postJson(route('pos.stock-conversions.store'), [
                'batch_id' => $ctx['fefoBatchId'],
                'source_variant_unit_id' => $ctx['cartonId'],
                'target_variant_unit_id' => $ctx['bottleId'],
                'source_quantity' => 1,
                'reason' => 'Tách đơn vị bán lẻ tại quầy POS',
                'idempotency_key' => 'pos-quick-conv-001',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.target_quantity', 24)
            ->assertJsonPath('data.target_unit_name', 'Chai')
            ->assertJsonPath('data.total_cost_moved', '204000.00');

        $this->assertNotEmpty($convResp->json('data.code'));

        // POS product search immediately reflects refreshed stock: Chai = 24, Thùng 24 = 1
        $searchData = $this->actingAs($ctx['manager'], 'admin')
            ->getJson(route('pos.products', ['q' => 'SC3-TRAXANH']))
            ->assertOk()
            ->json('data');

        $bottleCard = collect($searchData)->firstWhere('variantUnitId', $ctx['bottleId']);
        $cartonCard = collect($searchData)->firstWhere('variantUnitId', $ctx['cartonId']);
        $this->assertNotNull($bottleCard);
        $this->assertNotNull($cartonCard);
        $this->assertSame(24, $bottleCard['availableQuantity']);
        $this->assertSame(1, $cartonCard['availableQuantity']);

        // Manager can now immediately add 5 Chai to POS cart and complete checkout
        $this->actingAs($ctx['manager'], 'admin')
            ->postJson(route('pos.cart.items.add'), [
                'variant_unit_id' => $ctx['bottleId'],
                'quantity' => 5,
            ])
            ->assertOk()
            ->assertJsonPath('data.grand_total', '60000.00');

        $this->actingAs($ctx['manager'], 'admin')
            ->postJson(route('pos.checkout'), [
                'payments' => [
                    ['method_code' => 'CASH', 'amount' => 60000],
                ],
                'idempotency_key' => 'pos-sale-after-conv-001',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.grand_total', '60000.00');

        $this->assertSame([], Reconciler::violations());
    }

    public function test_cashier_without_inventory_convert_permission_does_not_see_shortcut_and_gets_403(): void
    {
        $ctx = $this->seedPosMultiUnitScenario();

        // Standard Cashier visits /pos -> 200 OK, NO quick-convert button and NO modal rendered
        $this->actingAs($ctx['cashier'], 'admin')
            ->get(route('pos.index'))
            ->assertOk()
            ->assertDontSee('Chuyển đổi đơn vị ngay')
            ->assertDontSee('pos-convert-modal');

        // Direct calls to POS conversion endpoints return 403 Forbidden
        $this->actingAs($ctx['cashier'], 'admin')
            ->getJson(route('pos.stock-conversions.options', [
                'variant_id' => $ctx['variantId'],
                'target_unit_id' => $ctx['bottleId'],
            ]))
            ->assertForbidden();

        $this->actingAs($ctx['cashier'], 'admin')
            ->postJson(route('pos.stock-conversions.store'), [
                'batch_id' => $ctx['fefoBatchId'],
                'source_variant_unit_id' => $ctx['cartonId'],
                'target_variant_unit_id' => $ctx['bottleId'],
                'source_quantity' => 1,
                'reason' => 'Cố gọi không có quyền',
            ])
            ->assertForbidden();
    }
}
