<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Modules\Admin\Models\Admin;
use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Cart\Contracts\CartServiceContract;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Order\Models\Order;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerEcommerceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    /**
     * @return array{admin: Admin, catId: int, brandId: int, unitId: int, slug: string}
     */
    private function seedStorefrontProduct(): array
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

        $cat = $categories->create([
            'name' => 'Sữa & Dinh dưỡng',
            'is_featured' => true,
            'meta_title' => 'Sữa chính hãng',
            'meta_description' => 'Sữa tươi, sữa bột chính hãng',
        ], $admin->id, $admin->name);
        $brand = $brands->create(['name' => 'Vinamilk'], $admin->id, $admin->name);

        $product = $products->createProduct([
            'name' => 'Sữa tươi tiệt trùng 1L',
            'category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_type' => 'SIMPLE',
            'sku' => 'VNM-1L',
            'status' => 'ACTIVE',
            'is_featured' => true,
            'meta_title' => 'Sữa tươi Vinamilk 1L SEO',
            'meta_description' => 'Mô tả SEO sữa tươi 1L',
        ], $admin->id, $admin->name);

        $unitId = $product->variants[0]->units[0]->id;

        $retailList = PriceList::query()->where('code', 'RETAIL')->sole();
        $wholesaleList = PriceList::query()->where('code', 'WHOLESALE')->sole();

        $priceLists->setPrice($retailList->id, $unitId, 1, 40000, reason: 'Giá lẻ', actorAdminId: $admin->id, actorName: $admin->name);
        $priceLists->setPrice($wholesaleList->id, $unitId, 1, 32000, reason: 'Giá sỉ', actorAdminId: $admin->id, actorName: $admin->name);

        $supplier = $suppliers->create(['name' => 'NCC VNM', 'phone' => '0901222333'], $admin->id, $admin->name);
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $unitId,
                'quantity' => 50,
                'unit_cost' => 28000,
                'batch_code' => 'BATCH-VNM-1',
                'expires_on' => now()->addMonths(4)->toDateString(),
            ]],
            supplierId: $supplier->id,
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        return [
            'admin' => $admin,
            'catId' => $cat->id,
            'brandId' => $brand->id,
            'unitId' => $unitId,
            'slug' => $product->slug,
        ];
    }

    public function test_homepage_catalog_search_filtering_seo_and_price_visibility(): void
    {
        ['admin' => $admin, 'catId' => $catId, 'brandId' => $brandId, 'slug' => $slug] = $this->seedStorefrontProduct();

        // Homepage renders DB slider, category, promotion, featured product
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Tạp Hóa Tươi Ngon Mỗi Ngày')
            ->assertSee('Sữa & Dinh dưỡng')
            ->assertSee('CHAO2026')
            ->assertSee('Sữa tươi tiệt trùng 1L');

        // Guest catalog filtering & search & SEO
        $this->get(route('products.index', [
            'q' => 'Sữa tươi',
            'category_id' => $catId,
            'brand_id' => $brandId,
            'price_min' => 35000,
            'price_max' => 45000,
            'sort' => 'price_asc',
        ]))
            ->assertOk()
            ->assertSee('Sữa tươi tiệt trùng 1L')
            ->assertSee('40.000')
            ->assertDontSee('32.000');

        // Product detail SEO & canonical URL + price visibility (guest sees 40.000, NOT wholesale 32.000)
        $this->get(route('products.show', $slug))
            ->assertOk()
            ->assertSee('Sữa tươi Vinamilk 1L SEO')
            ->assertSee('Mô tả SEO sữa tươi 1L')
            ->assertSee('40.000')
            ->assertDontSee('32.000');

        // Wholesale customer sees wholesale price 32.000
        /** @var CustomerAccountService $customerService */
        $customerService = app(CustomerAccountService::class);
        $wholesaleCust = $customerService->register('Đại lý Sỉ', '0919888777', null, 'Secret123!');
        $wholesaleGroup = CustomerGroup::query()->where('code', 'WHOLESALE')->sole();
        $customerService->changeGroup($wholesaleCust->id, $wholesaleGroup->id, $admin->id, $admin->name, 'Sỉ');

        $this->actingAs(Customer::query()->findOrFail($wholesaleCust->id), 'customer');
        $this->get(route('products.show', $slug))
            ->assertOk()
            ->assertSee('32.000');
    }

    public function test_guest_cart_login_merge_checkout_gateway_account_and_tracking(): void
    {
        config()->set('services.momo.partner_code', 'MOMO_TEST');
        config()->set('services.momo.secret_key', 'test-secret-123');
        config()->set('services.momo.endpoint', 'https://test.momo.vn/pay');

        ['unitId' => $unitId] = $this->seedStorefrontProduct();

        /** @var CustomerAccountService $customerService */
        $customerService = app(CustomerAccountService::class);
        $customerData = $customerService->register('Nguyễn Thị Hoa', '0977666555', 'hoa@example.com', 'Secret123!');

        // 1. Guest adds 2 items to session cart -> server calculates 2 * 40,000 = 80,000
        $this->post(route('cart.items.add'), ['variant_unit_id' => $unitId, 'quantity' => 2])
            ->assertRedirect(route('cart.index'));

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('80.000 ₫');

        // 2. Guest logs in -> guest cart merges into customer persistent cart
        $this->post(route('login.store'), [
            'identifier' => '0977666555',
            'password' => 'Secret123!',
        ])->assertRedirect(route('account.index'));

        /** @var CartServiceContract $carts */
        $carts = app(CartServiceContract::class);
        $mergedCart = $carts->getCart($customerData->id, null);
        $this->assertSame(2, $mergedCart->totalQuantity);

        // 3. Customer updates quantity to 6 (240,000) and manages address book
        $this->patch(route('cart.items.update', $unitId), ['quantity' => 6])
            ->assertRedirect(route('cart.index'));

        $this->post(route('account.addresses.store'), [
            'recipient_name' => 'Nguyễn Thị Hoa',
            'phone' => '0977666555',
            'address_line' => '99 Nguyễn Huệ',
            'district' => 'Quận 1',
            'province' => 'TP.HCM',
        ])->assertRedirect(route('account.index'));

        // 4. Checkout validation: CREDIT forbidden when credit_enabled = false
        $this->post(route('checkout.place'), [
            'fulfilment_type' => 'DELIVERY',
            'delivery_recipient_name' => 'Nguyễn Thị Hoa',
            'delivery_phone' => '0977666555',
            'delivery_address' => '99 Nguyễn Huệ, Q1',
            'payment_method_code' => 'CREDIT',
        ])->assertSessionHas('error');

        // 5. Place order with MOMO + promo CHAO2026 (-20,000 from 240,000 = 220,000)
        $this->post(route('checkout.place'), [
            'fulfilment_type' => 'DELIVERY',
            'delivery_recipient_name' => 'Nguyễn Thị Hoa',
            'delivery_phone' => '0977666555',
            'delivery_address' => '99 Nguyễn Huệ, Q1',
            'payment_method_code' => 'MOMO',
            'promo_code' => 'CHAO2026',
            'idempotency_key' => 'sf-chk-1',
        ])->assertRedirect();

        $order = Order::query()->where('customer_id', $customerData->id)->sole();
        $this->assertSame('220000.00', $order->grandTotal ?? $order->grand_total);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'payment_method_code' => 'MOMO',
            'status' => 'PENDING',
        ]);

        // 6. Order tracking & account order history + cancellation
        $this->get(route('orders.track', ['code' => $order->code, 'phone' => '0977666555']))
            ->assertOk()
            ->assertSee($order->code)
            ->assertSee('Chờ xác nhận');

        $this->get(route('account.orders.index'))
            ->assertOk()
            ->assertSee($order->code);

        $this->post(route('account.orders.cancel', $order->id), ['reason' => 'Đổi kế hoạch'])
            ->assertRedirect(route('account.orders.show', $order->id));

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'CANCELLED',
            'inventory_status' => 'RELEASED',
        ]);
    }
}
