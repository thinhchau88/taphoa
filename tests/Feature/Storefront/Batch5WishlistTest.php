<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Modules\Admin\Models\Admin;
use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\WishlistContract;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\Wishlist;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Models\Product;
use App\Modules\Promotion\Contracts\ProductDiscountAdmin;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Batch5WishlistTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    /**
     * @return array{admin: Admin, catId: int, brandId: int, supplierId: int}
     */
    private function seedBase(): array
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var BrandCatalog $brands */
        $brands = app(BrandCatalog::class);
        /** @var SupplierDirectory $suppliers */
        $suppliers = app(SupplierDirectory::class);

        $cat = $categories->create(['name' => 'Đồ ăn vặt', 'is_featured' => true], $admin->id, $admin->name);
        $brand = $brands->create(['name' => 'Oishi'], $admin->id, $admin->name);
        $supplier = $suppliers->create(['name' => 'NCC Oishi', 'phone' => '0901999000'], $admin->id, $admin->name);

        return ['admin' => $admin, 'catId' => $cat->id, 'brandId' => $brand->id, 'supplierId' => $supplier->id];
    }

    /**
     * @param  array{admin: Admin, catId: int, brandId: int, supplierId: int}  $base
     * @return array{id: int, slug: string, unitId: int}
     */
    private function createProduct(array $base, string $name, string $sku, int $price, int $stock = 10): array
    {
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var PriceListDirectory $priceLists */
        $priceLists = app(PriceListDirectory::class);
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);

        $product = $products->createProduct([
            'name' => $name,
            'category_id' => $base['catId'],
            'brand_id' => $base['brandId'],
            'product_type' => 'SIMPLE',
            'sku' => $sku,
            'status' => 'ACTIVE',
            'is_featured' => true,
        ], $base['admin']->id, $base['admin']->name);

        $unitId = $product->variants[0]->units[0]->id;
        $retail = PriceList::query()->where('code', 'RETAIL')->sole();
        $priceLists->setPrice($retail->id, $unitId, 1, $price, reason: 'Giá lẻ', actorAdminId: $base['admin']->id, actorName: $base['admin']->name);

        if ($stock > 0) {
            $receipts->createAndPostReceipt(
                items: [[
                    'variant_unit_id' => $unitId,
                    'quantity' => $stock,
                    'unit_cost' => (int) ($price * 0.6),
                    'batch_code' => 'LOT-'.$sku,
                    'expires_on' => now()->addMonths(6)->toDateString(),
                ]],
                supplierId: $base['supplierId'],
                actorAdminId: $base['admin']->id,
                actorName: $base['admin']->name,
            );
        }

        return ['id' => $product->id, 'slug' => $product->slug, 'unitId' => $unitId];
    }

    public function test_guest_wishlist_toggles_displays_and_merges_into_customer_db_on_login_without_duplicates(): void
    {
        $base = $this->seedBase();
        $admin = $base['admin'];
        $prodA = $this->createProduct($base, 'Snack Oishi Tôm Cay', 'OIS-TOM', 10000, 10);
        $prodB = $this->createProduct($base, 'Snack Oishi Hành', 'OIS-HANH', 12000, 10);
        $prodC = $this->createProduct($base, 'Snack Oishi Phô Mai', 'OIS-PMAI', 15000, 10);

        /** @var ProductDiscountAdmin $discountAdmin */
        $discountAdmin = app(ProductDiscountAdmin::class);
        $discountAdmin->create([
            'product_id' => $prodA['id'],
            'discount_type' => 'PERCENT',
            'discount_value' => 10,
            'is_active' => true,
        ], $admin->id, $admin->name);

        /** @var CustomerAccountService $customerAccounts */
        $customerAccounts = app(CustomerAccountService::class);
        $custDto = $customerAccounts->register(
            name: 'Khách Yêu Thích',
            phone: '0911444555',
            email: 'wishlist@example.test',
            password: 'Secret@12345',
        );
        /** @var WishlistContract $wishlists */
        $wishlists = app(WishlistContract::class);
        // Customer already has C and A in DB before guest login (tests deduplication + preserving C)
        $wishlists->add($custDto->id, $prodC['id']);
        $wishlists->add($custDto->id, $prodA['id']);

        // Guest saves A and B, then removes B -> session has [A]
        $this->postJson(route('wishlist.toggle', $prodA['id']))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('wishlisted', true)
            ->assertJsonPath('count', 1);

        $this->postJson(route('wishlist.toggle', $prodB['id']))
            ->assertOk()
            ->assertJsonPath('wishlisted', true)
            ->assertJsonPath('count', 2);

        // Guest views /yeu-thich -> sees A (with active discount 9.000 ₫ / -10% & Còn hàng) and B
        $this->get(route('wishlist.index'))
            ->assertOk()
            ->assertSee('Snack Oishi Tôm Cay')
            ->assertSee('Snack Oishi Hành')
            ->assertSee('-10%')
            ->assertSee('9.000 ₫')
            ->assertSee('Còn hàng')
            ->assertSee('data-wishlist-count>2</span>', false);

        // Guest logs in -> guest [A, B] merges into customer DB [C, A] -> final set {A, B, C} with zero duplicates
        $this->post(route('login'), [
            'identifier' => 'wishlist@example.test',
            'password' => 'Secret@12345',
        ])->assertRedirect(route('account.index'));

        $dbIds = Wishlist::query()->where('customer_id', $custDto->id)->pluck('product_id')->map(static fn ($id): int => (int) $id)->all();
        sort($dbIds);
        $expected = [$prodA['id'], $prodB['id'], $prodC['id']];
        sort($expected);
        $this->assertSame($expected, $dbIds);
        $this->assertSame([], session('wishlist_product_ids', []));

        // Account sidebar displays link to Wishlist; header shows count 3
        $this->get(route('account.index'))
            ->assertOk()
            ->assertSee('Sản phẩm yêu thích')
            ->assertSee('data-wishlist-count>3</span>', false);
    }

    public function test_wishlist_persistence_owner_isolation_and_inactive_soft_deleted_out_of_stock_lifecycle(): void
    {
        $base = $this->seedBase();
        $admin = $base['admin'];
        $prodActiveOos = $this->createProduct($base, 'Snack Hết Hàng', 'OIS-OOS', 10000, 0);
        $prodInactive = $this->createProduct($base, 'Snack Ngừng Bán', 'OIS-OFF', 10000, 10);
        $prodDeleted = $this->createProduct($base, 'Snack Đã Xóa', 'OIS-DEL', 10000, 10);

        /** @var CustomerAccountService $customerAccounts */
        $customerAccounts = app(CustomerAccountService::class);
        $c1 = Customer::query()->findOrFail($customerAccounts->register('Khách 1', '0922111222', 'w1@example.test', 'Secret@12345')->id);
        $c2 = Customer::query()->findOrFail($customerAccounts->register('Khách 2', '0922333444', 'w2@example.test', 'Secret@12345')->id);

        // Customer 1 saves all 3 products
        foreach ([$prodActiveOos['id'], $prodInactive['id'], $prodDeleted['id']] as $pid) {
            $this->actingAs($c1, 'customer')
                ->postJson(route('wishlist.toggle', $pid))
                ->assertOk()
                ->assertJsonPath('wishlisted', true);
        }

        // Duplicate prevention via contract add()
        app(WishlistContract::class)->add($c1->id, $prodActiveOos['id']);
        $this->assertSame(3, Wishlist::query()->where('customer_id', $c1->id)->count());

        // Customer 2 cannot remove Customer 1's wishlist entry
        $this->actingAs($c2, 'customer')
            ->deleteJson(route('wishlist.remove', $prodActiveOos['id']))
            ->assertOk();
        $this->assertSame(3, Wishlist::query()->where('customer_id', $c1->id)->count());

        // Lifecycle transitions: deactivate prodInactive and soft-delete prodDeleted
        Product::query()->where('id', $prodInactive['id'])->update(['status' => 'INACTIVE']);
        app(ProductCatalog::class)->deleteProduct($prodDeleted['id'], $admin->id, $admin->name);

        // All 3 rows are preserved in DB
        $this->assertSame(3, Wishlist::query()->where('customer_id', $c1->id)->count());

        // Customer 1 visits /yeu-thich -> 200 OK, safely renders OOS, Inactive, and Soft-Deleted items without crashing
        $this->actingAs($c1, 'customer')
            ->get(route('wishlist.index'))
            ->assertOk()
            ->assertSee('Snack Hết Hàng')
            ->assertSee('Hết hàng')
            ->assertSee('Snack Ngừng Bán')
            ->assertSee('Sản phẩm ngừng kinh doanh')
            ->assertSee('Snack Đã Xóa')
            ->assertSee('Sản phẩm không còn tồn tại')
            ->assertDontSee('product-card__add-btn', false);

        // Customer 1 removes all 3 items cleanly -> empty state
        foreach ([$prodActiveOos['id'], $prodInactive['id'], $prodDeleted['id']] as $pid) {
            $this->actingAs($c1, 'customer')
                ->delete(route('wishlist.remove', $pid))
                ->assertRedirect(route('wishlist.index'));
        }

        $this->assertSame(0, Wishlist::query()->where('customer_id', $c1->id)->count());
        $this->actingAs($c1, 'customer')
            ->get(route('wishlist.index'))
            ->assertOk()
            ->assertSee('Chưa có sản phẩm yêu thích');
    }
}
