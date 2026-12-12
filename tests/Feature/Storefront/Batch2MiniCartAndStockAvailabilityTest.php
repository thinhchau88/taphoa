<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Modules\Admin\Models\Admin;
use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Inventory\Contracts\StockAllocator;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Inventory\Enums\BatchStatus;
use App\Modules\Inventory\Models\InventoryBatch;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductVariantUnit;
use App\Modules\Product\Models\Unit;
use App\Modules\Setting\Contracts\SettingReader;
use App\Modules\Setting\Models\Setting;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Batch2MiniCartAndStockAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    /**
     * Create a multi-unit product with CAN (basis, factor 1) and CARTON (factor 24) priced in RETAIL.
     *
     * @return array{admin: Admin, supplierId: int, productId: int, slug: string, canUnitId: int, cartonUnitId: int}
     */
    private function seedMultiUnitBeverage(int $minShelfLifeDays = 0): array
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var BrandCatalog $brands */
        $brands = app(BrandCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var PriceListDirectory $priceLists */
        $priceLists = app(PriceListDirectory::class);
        /** @var SupplierDirectory $suppliers */
        $suppliers = app(SupplierDirectory::class);

        $cat = $categories->create(['name' => 'Bia & Nước ngọt', 'is_featured' => true], $admin->id, $admin->name);
        $brand = $brands->create(['name' => 'Tiger'], $admin->id, $admin->name);
        $canUnit = Unit::query()->where('code', 'LON')->first() ?? Unit::query()->orderBy('id')->firstOrFail();
        $cartonUnit = Unit::query()->where('code', 'THUNG')->first() ?? Unit::query()->where('id', '!=', $canUnit->id)->firstOrFail();

        $product = $products->createProduct([
            'name' => 'Bia Tiger 330ml',
            'category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_type' => 'SIMPLE',
            'sku' => 'TIG-330',
            'unit_id' => $canUnit->id,
            'status' => 'ACTIVE',
            'is_featured' => true,
            'track_expiry' => true,
            'min_shelf_life_days' => $minShelfLifeDays,
        ], $admin->id, $admin->name);

        $variantId = $product->variants[0]->id;
        $canUnitId = $product->variants[0]->units[0]->id;

        $cartonUnitRow = ProductVariantUnit::query()->create([
            'product_variant_id' => $variantId,
            'unit_id' => $cartonUnit->id,
            'conversion_factor' => 24,
            'is_basis' => false,
            'sku' => 'TIG-330-THUNG',
            'is_sellable_online' => true,
            'is_sellable_pos' => true,
            'is_purchasable' => true,
            'is_active' => true,
        ]);
        $cartonUnitId = $cartonUnitRow->id;

        $retailList = PriceList::query()->where('code', 'RETAIL')->sole();
        $priceLists->setPrice($retailList->id, $canUnitId, 1, 18000, reason: 'Giá lon', actorAdminId: $admin->id, actorName: $admin->name);
        $priceLists->setPrice($retailList->id, $cartonUnitId, 1, 410000, reason: 'Giá thùng', actorAdminId: $admin->id, actorName: $admin->name);

        $supplier = $suppliers->create(['name' => 'NCC Tiger', 'phone' => '0901333444'], $admin->id, $admin->name);

        return [
            'admin' => $admin,
            'supplierId' => $supplier->id,
            'productId' => $product->id,
            'slug' => $product->slug,
            'canUnitId' => $canUnitId,
            'cartonUnitId' => $cartonUnitId,
        ];
    }

    public function test_unit_isolated_stock_availability_never_converts_between_carton_and_can(): void
    {
        $seeded = $this->seedMultiUnitBeverage();
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        /** @var StockQuery $stockQuery */
        $stockQuery = app(StockQuery::class);

        // Receive 1 CARTON only; 0 CAN in stock
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $seeded['cartonUnitId'],
                'quantity' => 1,
                'unit_cost' => 360000,
                'batch_code' => 'LOT-CARTON-1',
                'expires_on' => now()->addMonths(6)->toDateString(),
            ]],
            supplierId: $seeded['supplierId'],
            actorAdminId: $seeded['admin']->id,
            actorName: $seeded['admin']->name,
        );

        // Strict unit isolation: CARTON = 1, CAN = 0 (never auto-converts 1 CARTON -> 24 CAN)
        $this->assertSame(1, $stockQuery->sellableAvailability($seeded['cartonUnitId']));
        $this->assertSame(0, $stockQuery->sellableAvailability($seeded['canUnitId']));
        $this->assertSame([
            $seeded['cartonUnitId'] => 1,
            $seeded['canUnitId'] => 0,
        ], $stockQuery->sellableAvailabilityMany([$seeded['cartonUnitId'], $seeded['canUnitId']]));

        // Homepage product card uses default basis unit (CAN = 0) -> shows Hết hàng, hides quick-add
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Bia Tiger 330ml')
            ->assertSee('Hết hàng')
            ->assertDontSee('product-card__add-btn', false);

        // Product detail shows both units independently: CARTON = Còn hàng, CAN = Hết hàng
        $this->get(route('products.show', $seeded['slug']))
            ->assertOk()
            ->assertSee('Còn hàng')
            ->assertSee('Hết hàng')
            ->assertSee('value="'.$seeded['cartonUnitId'].'"', false);

        // Attempting to add CAN (0 stock) to cart is rejected even though CARTON has 1 in stock
        $this->postJson(route('cart.items.add'), [
            'variant_unit_id' => $seeded['canUnitId'],
            'quantity' => 1,
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'cart.out_of_stock');

        // Adding 1 CARTON succeeds
        $this->postJson(route('cart.items.add'), [
            'variant_unit_id' => $seeded['cartonUnitId'],
            'quantity' => 1,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.totalQuantity', 1);
    }

    public function test_sellable_availability_excludes_blocked_expired_depleted_reserved_and_min_shelf_life_batches(): void
    {
        $seeded = $this->seedMultiUnitBeverage(minShelfLifeDays: 14);
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        /** @var StockQuery $stockQuery */
        $stockQuery = app(StockQuery::class);
        /** @var StockAllocator $allocator */
        $allocator = app(StockAllocator::class);

        // 1. Valid batch (expires in 60 days >= 14 min shelf life): qty 10
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $seeded['canUnitId'],
                'quantity' => 10,
                'unit_cost' => 12000,
                'batch_code' => 'LOT-VALID',
                'expires_on' => now()->addDays(60)->toDateString(),
            ]],
            supplierId: $seeded['supplierId'],
            actorAdminId: $seeded['admin']->id,
            actorName: $seeded['admin']->name,
        );

        // 2. Batch without expiry date (allowed by fallback policy): qty 4
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $seeded['canUnitId'],
                'quantity' => 4,
                'unit_cost' => 12000,
                'batch_code' => 'LOT-NO-EXP',
                'expires_on' => null,
            ]],
            supplierId: $seeded['supplierId'],
            actorAdminId: $seeded['admin']->id,
            actorName: $seeded['admin']->name,
        );

        // 3. Batch violating min_shelf_life_days (expires in 5 days < 14): qty 20 -> EXCLUDED
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $seeded['canUnitId'],
                'quantity' => 20,
                'unit_cost' => 12000,
                'batch_code' => 'LOT-SHORT-SHELF',
                'expires_on' => now()->addDays(5)->toDateString(),
            ]],
            supplierId: $seeded['supplierId'],
            actorAdminId: $seeded['admin']->id,
            actorName: $seeded['admin']->name,
        );

        // 4. Expired batch (expires yesterday): qty 15 -> EXCLUDED
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $seeded['canUnitId'],
                'quantity' => 15,
                'unit_cost' => 12000,
                'batch_code' => 'LOT-EXPIRED',
                'expires_on' => now()->subDay()->toDateString(),
            ]],
            supplierId: $seeded['supplierId'],
            actorAdminId: $seeded['admin']->id,
            actorName: $seeded['admin']->name,
        );

        // 5. Blocked batch (future expiry, status = BLOCKED): qty 30 -> EXCLUDED
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $seeded['canUnitId'],
                'quantity' => 30,
                'unit_cost' => 12000,
                'batch_code' => 'LOT-BLOCKED',
                'expires_on' => now()->addDays(90)->toDateString(),
            ]],
            supplierId: $seeded['supplierId'],
            actorAdminId: $seeded['admin']->id,
            actorName: $seeded['admin']->name,
        );
        InventoryBatch::query()->where('batch_code', 'LOT-BLOCKED')->update(['status' => BatchStatus::BLOCKED->value]);

        // 6. Depleted batch status: qty 7 -> EXCLUDED
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $seeded['canUnitId'],
                'quantity' => 7,
                'unit_cost' => 12000,
                'batch_code' => 'LOT-DEPLETED',
                'expires_on' => now()->addDays(90)->toDateString(),
            ]],
            supplierId: $seeded['supplierId'],
            actorAdminId: $seeded['admin']->id,
            actorName: $seeded['admin']->name,
        );
        DB::table('inventory_batches')->where('batch_code', 'LOT-DEPLETED')->update(['status' => 'DEPLETED']);

        // 7. EXPIRED status batch (even with future date): qty 5 -> EXCLUDED
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $seeded['canUnitId'],
                'quantity' => 5,
                'unit_cost' => 12000,
                'batch_code' => 'LOT-STATUS-EXPIRED',
                'expires_on' => now()->addDays(90)->toDateString(),
            ]],
            supplierId: $seeded['supplierId'],
            actorAdminId: $seeded['admin']->id,
            actorName: $seeded['admin']->name,
        );
        DB::table('inventory_batches')->where('batch_code', 'LOT-STATUS-EXPIRED')->update(['status' => 'EXPIRED']);

        // Only LOT-VALID (10) + LOT-NO-EXP (4) = 14 are sellable
        $this->assertSame(14, $stockQuery->sellableAvailability($seeded['canUnitId']));

        // Reserve 6 units -> sellable drops from 14 to 8
        $allocator->reserve('TEST_REF', 999, [
            ['variant_unit_id' => $seeded['canUnitId'], 'quantity' => 6],
        ]);
        $this->assertSame(8, $stockQuery->sellableAvailability($seeded['canUnitId']));

        // Adding 9 units to cart fails (only 8 sellable)
        $this->postJson(route('cart.items.add'), [
            'variant_unit_id' => $seeded['canUnitId'],
            'quantity' => 9,
        ])->assertStatus(422);

        // Adding 8 units succeeds
        $this->postJson(route('cart.items.add'), [
            'variant_unit_id' => $seeded['canUnitId'],
            'quantity' => 8,
        ])->assertOk()->assertJsonPath('data.totalQuantity', 8);
    }

    public function test_mini_cart_ajax_workflow_free_shipping_and_cart_page_for_guest_and_customer(): void
    {
        $seeded = $this->seedMultiUnitBeverage();
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);

        Setting::query()->where('group', 'shipping')->where('key', 'flat_fee')->update(['value' => '25000']);
        Setting::query()->where('group', 'shipping')->where('key', 'free_threshold')->update(['value' => '100000']);
        app(SettingReader::class)->flush();

        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $seeded['canUnitId'],
                'quantity' => 20,
                'unit_cost' => 12000,
                'batch_code' => 'LOT-MINI-1',
                'expires_on' => now()->addMonths(6)->toDateString(),
            ]],
            supplierId: $seeded['supplierId'],
            actorAdminId: $seeded['admin']->id,
            actorName: $seeded['admin']->name,
        );

        // 1. Empty Mini Cart for guest
        $this->getJson(route('cart.mini'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.totalQuantity', 0)
            ->assertJsonPath('data.subtotal_formatted', '0 ₫')
            ->assertJsonPath('data.free_shipping.enabled', true)
            ->assertJsonPath('data.free_shipping.qualified', false);

        // 2. Guest adds 2 CAN (2 * 18,000 = 36,000; 64,000 remaining for free shipping)
        $addRes = $this->postJson(route('cart.items.add'), [
            'variant_unit_id' => $seeded['canUnitId'],
            'quantity' => 2,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.totalQuantity', 2)
            ->assertJsonPath('data.subtotal', '36000.00')
            ->assertJsonPath('data.subtotal_formatted', '36.000 ₫')
            ->assertJsonPath('data.free_shipping.remaining', 64000)
            ->assertJsonPath('data.free_shipping.qualified', false);

        $html = (string) $addRes->json('html');
        $this->assertStringContainsString('Bia Tiger 330ml', $html);
        $this->assertStringContainsString('Xem giỏ hàng', $html);

        // 3. Guest updates to 6 CAN (6 * 18,000 = 108,000 >= 100,000 -> qualified for free shipping!)
        $this->patchJson(route('cart.items.update', $seeded['canUnitId']), ['quantity' => 6])
            ->assertOk()
            ->assertJsonPath('data.totalQuantity', 6)
            ->assertJsonPath('data.subtotal', '108000.00')
            ->assertJsonPath('data.free_shipping.qualified', true)
            ->assertJsonPath('data.free_shipping.remaining', 0);

        // 4. Full Cart page renders free-shipping progress bar, stepper, thumbnail cell, 73/27 layout
        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('class="cart-layout"', false)
            ->assertSee('shipping-progress--qualified', false)
            ->assertSee('data-qty-stepper', false)
            ->assertSee('108.000 ₫');

        // 5. Guest removes item -> empty cart again
        $this->deleteJson(route('cart.items.remove', $seeded['canUnitId']))
            ->assertOk()
            ->assertJsonPath('data.totalQuantity', 0)
            ->assertJsonPath('data.subtotal', '0.00');

        // 6. Authenticated customer mini cart workflow
        /** @var CustomerAccountService $customerAccounts */
        $customerAccounts = app(CustomerAccountService::class);
        $custDto = $customerAccounts->register(
            name: 'Khách Mini Cart',
            phone: '0912345678',
            email: 'minicart@example.test',
            password: 'Secret@12345',
        );
        $customer = Customer::query()->findOrFail($custDto->id);

        $authAdd = $this->actingAs($customer, 'customer')
            ->postJson(route('cart.items.add'), [
                'variant_unit_id' => $seeded['canUnitId'],
                'quantity' => 3,
            ])
            ->assertOk()
            ->assertJsonPath('data.totalQuantity', 3)
            ->assertJsonPath('data.subtotal', '54000.00');

        $this->assertStringContainsString('Thanh toán', (string) $authAdd->json('html'));
    }

    public function test_unavailable_and_deactivated_cart_items_are_handled_safely_and_blocked_at_checkout(): void
    {
        $seeded = $this->seedMultiUnitBeverage();
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        /** @var CustomerAccountService $customerAccounts */
        $customerAccounts = app(CustomerAccountService::class);

        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $seeded['canUnitId'],
                'quantity' => 5,
                'unit_cost' => 12000,
                'batch_code' => 'LOT-SAFE-1',
                'expires_on' => now()->addMonths(6)->toDateString(),
            ]],
            supplierId: $seeded['supplierId'],
            actorAdminId: $seeded['admin']->id,
            actorName: $seeded['admin']->name,
        );

        $custDto = $customerAccounts->register(
            name: 'Khách Kiểm Kho',
            phone: '0987654321',
            email: 'safecart@example.test',
            password: 'Secret@12345',
        );
        $customer = Customer::query()->findOrFail($custDto->id);

        $this->actingAs($customer, 'customer')
            ->postJson(route('cart.items.add'), [
                'variant_unit_id' => $seeded['canUnitId'],
                'quantity' => 3,
            ])
            ->assertOk();

        // Case A: Batch becomes BLOCKED after item is already in cart
        InventoryBatch::query()->where('batch_code', 'LOT-SAFE-1')->update(['status' => BatchStatus::BLOCKED->value]);

        // Mini cart flags item as unavailable (is_available = false, available_quantity = 0) without crashing
        $this->actingAs($customer, 'customer')
            ->getJson(route('cart.mini'))
            ->assertOk()
            ->assertJsonPath('data.has_unavailable_items', true)
            ->assertJsonPath('data.items.0.is_available', false)
            ->assertJsonPath('data.items.0.available_quantity', 0);

        // Attempting checkout is cleanly blocked (0 orders created)
        $this->actingAs($customer, 'customer')
            ->post(route('checkout.place'), [
                'fulfilment_type' => 'DELIVERY',
                'delivery_recipient_name' => 'Khách Kiểm Kho',
                'delivery_phone' => '0987654321',
                'delivery_address' => '123 Lê Lợi',
                'payment_method_code' => 'COD',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, DB::table('orders')->count());

        // Case B: Product is deactivated -> Mini Cart & Cart Page safely exclude it and show a notice
        Product::query()->where('id', $seeded['productId'])->update(['status' => 'INACTIVE']);

        $miniDeactivated = $this->actingAs($customer, 'customer')
            ->getJson(route('cart.mini'))
            ->assertOk()
            ->assertJsonPath('data.itemCount', 0)
            ->assertJsonPath('data.subtotal', '0.00');

        $this->assertNotEmpty($miniDeactivated->json('data.unavailable_notices'));

        $this->actingAs($customer, 'customer')
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('ngừng bán trực tuyến');
    }
}
