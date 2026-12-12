<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Modules\Admin\Models\Admin;
use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Models\ProductVariantUnit;
use App\Modules\Product\Models\Unit;
use App\Modules\Promotion\Contracts\ProductDiscountAdmin;
use App\Modules\Promotion\Contracts\ProductDiscountResolver;
use App\Modules\Promotion\Contracts\PromotionAdmin;
use App\Modules\Promotion\Models\ProductDiscount;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Batch4ProductDiscountsAndCouponTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    /**
     * @return array{admin: Admin, productId: int, slug: string, variantId: int, canUnitId: int, cartonUnitId: int, otherProductId: int, otherUnitId: int}
     */
    private function seedDiscountCatalog(): array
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
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);

        $cat = $categories->create(['name' => 'Đồ uống KM', 'is_featured' => true], $admin->id, $admin->name);
        $brand = $brands->create(['name' => 'Heineken'], $admin->id, $admin->name);
        $supplier = $suppliers->create(['name' => 'NCC Heineken', 'phone' => '0901777888'], $admin->id, $admin->name);

        $canUnit = Unit::query()->where('code', 'LON')->first() ?? Unit::query()->orderBy('id')->firstOrFail();
        $cartonUnit = Unit::query()->where('code', 'THUNG')->first() ?? Unit::query()->where('id', '!=', $canUnit->id)->firstOrFail();

        $prod = $products->createProduct([
            'name' => 'Bia Heineken 330ml',
            'category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_type' => 'SIMPLE',
            'sku' => 'HNK-330',
            'unit_id' => $canUnit->id,
            'status' => 'ACTIVE',
            'is_featured' => true,
        ], $admin->id, $admin->name);

        $variantId = $prod->variants[0]->id;
        $canUnitId = $prod->variants[0]->units[0]->id;

        $cartonUnitRow = ProductVariantUnit::query()->create([
            'product_variant_id' => $variantId,
            'unit_id' => $cartonUnit->id,
            'conversion_factor' => 24,
            'is_basis' => false,
            'sku' => 'HNK-330-THUNG',
            'is_sellable_online' => true,
            'is_sellable_pos' => true,
            'is_purchasable' => true,
            'is_active' => true,
        ]);
        $cartonUnitId = $cartonUnitRow->id;

        $other = $products->createProduct([
            'name' => 'Nước suối Lavie 500ml',
            'category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_type' => 'SIMPLE',
            'sku' => 'LAV-500',
            'unit_id' => $canUnit->id,
            'status' => 'ACTIVE',
            'is_featured' => true,
        ], $admin->id, $admin->name);
        $otherUnitId = $other->variants[0]->units[0]->id;

        $retailList = PriceList::query()->where('code', 'RETAIL')->sole();
        $wholesaleList = PriceList::query()->where('code', 'WHOLESALE')->sole();

        $priceLists->setPrice($retailList->id, $canUnitId, 1, 100000, reason: 'Giá lẻ lon', actorAdminId: $admin->id, actorName: $admin->name);
        $priceLists->setPrice($wholesaleList->id, $canUnitId, 1, 30000, reason: 'Giá sỉ lon', actorAdminId: $admin->id, actorName: $admin->name);
        $priceLists->setPrice($retailList->id, $cartonUnitId, 1, 500000, reason: 'Giá lẻ thùng', actorAdminId: $admin->id, actorName: $admin->name);
        $priceLists->setPrice($retailList->id, $otherUnitId, 1, 100000, reason: 'Giá lẻ Lavie', actorAdminId: $admin->id, actorName: $admin->name);

        $receipts->createAndPostReceipt(
            items: [
                [
                    'variant_unit_id' => $canUnitId,
                    'quantity' => 50,
                    'unit_cost' => 20000,
                    'batch_code' => 'LOT-HNK-CAN',
                    'expires_on' => now()->addMonths(6)->toDateString(),
                ],
                [
                    'variant_unit_id' => $cartonUnitId,
                    'quantity' => 10,
                    'unit_cost' => 380000,
                    'batch_code' => 'LOT-HNK-CARTON',
                    'expires_on' => now()->addMonths(6)->toDateString(),
                ],
                [
                    'variant_unit_id' => $otherUnitId,
                    'quantity' => 50,
                    'unit_cost' => 5000,
                    'batch_code' => 'LOT-LAV',
                    'expires_on' => now()->addMonths(6)->toDateString(),
                ],
            ],
            supplierId: $supplier->id,
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        return [
            'admin' => $admin,
            'productId' => $prod->id,
            'slug' => $prod->slug,
            'variantId' => $variantId,
            'canUnitId' => $canUnitId,
            'cartonUnitId' => $cartonUnitId,
            'otherProductId' => $other->id,
            'otherUnitId' => $otherUnitId,
        ];
    }

    public function test_percentage_fixed_precedence_dates_capping_countdown_and_admin_crud_with_integrity(): void
    {
        $seeded = $this->seedDiscountCatalog();
        $admin = $seeded['admin'];
        /** @var ProductDiscountAdmin $discountAdmin */
        $discountAdmin = app(ProductDiscountAdmin::class);
        /** @var ProductDiscountResolver $resolver */
        $resolver = app(ProductDiscountResolver::class);

        // 1. Admin CRUD: create product-wide 5% discount with NO ends_at (must NOT show fake countdown)
        $this->actingAs($admin, 'admin')
            ->post(route('admin.product-discounts.store'), [
                'product_id' => $seeded['productId'],
                'discount_type' => 'PERCENT',
                'discount_value' => 5,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.product-discounts.index'));

        $productWide = ProductDiscount::query()->where('product_id', $seeded['productId'])->whereNull('product_variant_unit_id')->sole();

        // Audit log recorded
        $this->assertTrue(DB::table('audit_logs')->where('action', 'product_discount.created')->where('auditable_id', $productWide->id)->exists());

        // Overlap rejection on same scope
        $this->actingAs($admin, 'admin')
            ->post(route('admin.product-discounts.store'), [
                'product_id' => $seeded['productId'],
                'discount_type' => 'PERCENT',
                'discount_value' => 10,
                'is_active' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        // Unit/product mismatch rejected at service & DB FK level
        try {
            $discountAdmin->create([
                'product_id' => $seeded['productId'],
                'product_variant_unit_id' => $seeded['otherUnitId'],
                'discount_type' => 'FIXED',
                'discount_value' => 5000,
                'is_active' => true,
            ], $admin->id, $admin->name);
            $this->fail('Mismatched product/unit must be rejected.');
        } catch (BusinessException $e) {
            $this->assertSame('product_discount.unit_product_mismatch', $e->errorCode());
        }

        $fkRejected = false;
        try {
            DB::table('product_discounts')->insert([
                'product_id' => $seeded['otherProductId'],
                'product_variant_id' => $seeded['variantId'],
                'product_variant_unit_id' => $seeded['canUnitId'],
                'discount_type' => 'FIXED',
                'discount_value' => '5000.00',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            $fkRejected = true;
        }
        $this->assertTrue($fkRejected, 'Composite FK must reject mismatched variant/product pair.');

        // Admin rejects FIXED > current retail selling price (120,000 > 100,000)
        try {
            $discountAdmin->create([
                'product_id' => $seeded['otherProductId'],
                'product_variant_unit_id' => $seeded['otherUnitId'],
                'discount_type' => 'FIXED',
                'discount_value' => 120000,
                'is_active' => true,
            ], $admin->id, $admin->name);
            $this->fail('Fixed discount exceeding retail price must be blocked in Admin.');
        } catch (BusinessException $e) {
            $this->assertSame('product_discount.fixed_exceeds_price', $e->errorCode());
        }

        // 2. Unit-specific FIXED discount on CARTON (50,000 VND) with ends_at overrides product-wide 5% without stacking
        $endsAt = now()->addDays(2);
        $unitDisc = $discountAdmin->create([
            'product_id' => $seeded['productId'],
            'product_variant_unit_id' => $seeded['cartonUnitId'],
            'discount_type' => 'FIXED',
            'discount_value' => 50000,
            'starts_at' => now()->subHour(),
            'ends_at' => $endsAt,
            'is_active' => true,
        ], $admin->id, $admin->name);

        $resolvedCan = $resolver->resolveForUnit($seeded['productId'], $seeded['canUnitId'], Money::of(100000));
        $resolvedCarton = $resolver->resolveForUnit($seeded['productId'], $seeded['cartonUnitId'], Money::of(500000));

        $this->assertNotNull($resolvedCan);
        $this->assertSame('95000.00', $resolvedCan->finalUnitPrice->toDecimal());
        $this->assertSame('-5%', $resolvedCan->label);
        $this->assertNull($resolvedCan->endsAtIso);

        $this->assertNotNull($resolvedCarton);
        $this->assertSame('450000.00', $resolvedCarton->finalUnitPrice->toDecimal());
        $this->assertSame('-50.000 ₫', $resolvedCarton->label);
        $this->assertNotNull($resolvedCarton->endsAtIso);

        // Storefront homepage card shows -5%, 95.000 ₫, 100.000 ₫, and NO fake countdown on CAN (ends_at = null)
        $homeRes = $this->get(route('home'))->assertOk();
        $homeRes->assertSee('-5%')
            ->assertSee('95.000 ₫')
            ->assertSee('100.000 ₫')
            ->assertDontSee('data-countdown-end', false);

        // Product detail shows countdown ONLY on CARTON (which has ends_at)
        $detailHtml = (string) $this->get(route('products.show', $seeded['slug']))->assertOk()->getContent();
        $this->assertSame(1, substr_count($detailHtml, 'data-countdown-end'));
        $this->assertStringContainsString('-50.000 ₫', $detailHtml);
        $this->assertStringContainsString('450.000 ₫', $detailHtml);

        // 3. Dynamic runtime capping: FIXED 40,000 valid for retail (100,000), resolved against wholesale price (30,000) -> 0 ₫ (never negative!)
        $discountAdmin->create([
            'product_id' => $seeded['productId'],
            'product_variant_unit_id' => $seeded['canUnitId'],
            'discount_type' => 'FIXED',
            'discount_value' => 40000,
            'is_active' => true,
        ], $admin->id, $admin->name);

        $capped = $resolver->resolveForUnit($seeded['productId'], $seeded['canUnitId'], Money::of(30000));
        $this->assertNotNull($capped);
        $this->assertTrue($capped->wasCapped);
        $this->assertSame('0.00', $capped->finalUnitPrice->toDecimal());
        $this->assertSame('30000.00', $capped->discountPerUnit->toDecimal());

        // 4. Future, expired, and toggled-inactive discounts are not applied
        $discountAdmin->create([
            'product_id' => $seeded['otherProductId'],
            'discount_type' => 'PERCENT',
            'discount_value' => 15,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(5),
            'is_active' => true,
        ], $admin->id, $admin->name);
        $this->assertNull($resolver->resolveForUnit($seeded['otherProductId'], $seeded['otherUnitId'], Money::of(100000)));

        $discountAdmin->create([
            'product_id' => $seeded['otherProductId'],
            'discount_type' => 'PERCENT',
            'discount_value' => 20,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->subHour(),
            'is_active' => true,
        ], $admin->id, $admin->name);
        $this->assertNull($resolver->resolveForUnit($seeded['otherProductId'], $seeded['otherUnitId'], Money::of(100000)));

        // Toggle & Delete write audit logs
        $this->actingAs($admin, 'admin')->post(route('admin.product-discounts.toggle', $unitDisc->id))->assertRedirect();
        $this->assertFalse(ProductDiscount::query()->findOrFail($unitDisc->id)->is_active);
        $this->actingAs($admin, 'admin')->delete(route('admin.product-discounts.destroy', $unitDisc->id))->assertRedirect();
        $this->assertDatabaseMissing('product_discounts', ['id' => $unitDisc->id]);
    }

    public function test_product_discount_combines_with_one_coupon_forbids_multiple_coupons_and_preserves_order_snapshots(): void
    {
        $seeded = $this->seedDiscountCatalog();
        $admin = $seeded['admin'];

        /** @var ProductDiscountAdmin $discountAdmin */
        $discountAdmin = app(ProductDiscountAdmin::class);
        /** @var PromotionAdmin $promotionAdmin */
        $promotionAdmin = app(PromotionAdmin::class);
        /** @var CustomerAccountService $customerAccounts */
        $customerAccounts = app(CustomerAccountService::class);

        // Product-level 10% discount on Bia Heineken (100,000 -> 90,000 per unit)
        $disc = $discountAdmin->create([
            'product_id' => $seeded['productId'],
            'discount_type' => 'PERCENT',
            'discount_value' => 10,
            'ends_at' => now()->addDays(3),
            'is_active' => true,
        ], $admin->id, $admin->name);

        // Single coupon: 10% off order, min eligible post-product-discount subtotal = 150,000 VND
        $promotionAdmin->create([
            'code' => 'COMBO10',
            'name' => 'Giảm thêm 10% đơn hàng',
            'scope' => 'ORDER',
            'discount_type' => 'PERCENT',
            'discount_value' => '10',
            'min_order_amount' => '150000',
            'is_stackable' => false,
            'applies_to_all_groups' => true,
            'is_active' => true,
        ], $admin->id, $admin->name);

        $custDto = $customerAccounts->register(
            name: 'Khách Kết Hợp KM',
            phone: '0911223344',
            email: 'combo@example.test',
            password: 'Secret@12345',
        );
        $customer = Customer::query()->findOrFail($custDto->id);

        // Add qty 2 -> gross = 200,000; product discount = 20,000; post-product-discount subtotal = 180,000
        $this->actingAs($customer, 'customer')
            ->postJson(route('cart.items.add'), [
                'variant_unit_id' => $seeded['canUnitId'],
                'quantity' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('data.items_gross_subtotal', '200000.00')
            ->assertJsonPath('data.product_discount_total', '20000.00')
            ->assertJsonPath('data.subtotal', '180000.00')
            ->assertJsonPath('data.items.0.discount_label', '-10%');

        // Cart & Checkout views show separated Gross & Product Discount
        $this->actingAs($customer, 'customer')
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Giảm giá sản phẩm')
            ->assertSee('-20.000 ₫')
            ->assertSee('180.000 ₫');

        $this->actingAs($customer, 'customer')
            ->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('Giảm giá sản phẩm')
            ->assertSee('-20.000 ₫');

        // Reject multiple coupon codes in one checkout (comma/space separated or promo_codes array)
        $this->actingAs($customer, 'customer')
            ->post(route('checkout.place'), [
                'fulfilment_type' => 'PICKUP',
                'payment_method_code' => 'COD',
                'promo_code' => 'COMBO10,CHAO2026',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($customer, 'customer')
            ->post(route('checkout.place'), [
                'fulfilment_type' => 'PICKUP',
                'payment_method_code' => 'COD',
                'promo_code' => 'COMBO10',
                'promo_codes' => ['COMBO10', 'CHAO2026'],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, Order::query()->count());

        // Checkout with ONE valid coupon COMBO10:
        // gross = 200,000 | product discount = 20,000 | line_total = 180,000
        // coupon 10% on 180,000 = 18,000 | net_amount = 162,000 | shipping = 0 | grand_total = 162,000
        $this->actingAs($customer, 'customer')
            ->post(route('checkout.place'), [
                'fulfilment_type' => 'PICKUP',
                'payment_method_code' => 'COD',
                'promo_code' => 'COMBO10',
            ])
            ->assertRedirect();

        $order = Order::query()->sole();
        $item = OrderItem::query()->where('order_id', $order->id)->sole();

        $this->assertSame('200000.00', $order->items_subtotal);
        $this->assertSame('20000.00', $order->items_discount_total);
        $this->assertSame('18000.00', $order->order_discount_amount);
        $this->assertSame('0.00', $order->shipping_fee);
        $this->assertSame('162000.00', $order->grand_total);

        $this->assertSame('100000.00', $item->unit_price);
        $this->assertSame('20000.00', $item->discount_amount);
        $this->assertSame('180000.00', $item->line_total);
        $this->assertSame('18000.00', $item->order_discount_allocated);
        $this->assertSame('162000.00', $item->net_amount);

        // Immutability: deleting the live product discount MUST NOT alter the persisted order snapshot
        $discountAdmin->delete($disc->id, $admin->id, $admin->name);
        $order->refresh();
        $item->refresh();
        $this->assertSame('162000.00', $order->grand_total);
        $this->assertSame('20000.00', $item->discount_amount);
        $this->assertSame('18000.00', $item->order_discount_allocated);
    }
}
