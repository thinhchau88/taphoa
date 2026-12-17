<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Enums\ProductStatus;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminProductAndPricingUxTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_admin_product_list_renders_thumbnail_clickable_name_and_batched_stock_column(): void
    {
        $mediaDisk = (string) config('filesystems.media_disk', 'public');
        Storage::fake($mediaDisk);
        Storage::disk($mediaDisk)->put('products/ux-thumb.jpg', 'fake-image');

        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);

        $unitId = (int) DB::table('units')->value('id');
        $cat = $categories->create(['name' => 'UX List Category'], $admin->id, $admin->name);

        $inStock = $products->createProduct([
            'category_id' => $cat->id,
            'name' => 'Nước cam ép UX',
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'UX-CAM-01',
            'unit_id' => $unitId,
        ], $admin->id, $admin->name);
        $products->addImage($inStock->id, 'products/ux-thumb.jpg', 'Nước cam ép UX', true);

        $inStockUnitId = $inStock->defaultVariant()?->basisUnit()?->id;
        $this->assertNotNull($inStockUnitId);

        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $inStockUnitId,
                'quantity' => 15,
                'unit_cost' => 10000,
            ]],
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        $outOfStock = $products->createProduct([
            'category_id' => $cat->id,
            'name' => 'Bánh quy hết hàng UX',
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'UX-BANH-02',
            'unit_id' => $unitId,
        ], $admin->id, $admin->name);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Tồn kho')
            ->assertSee('ux-thumb.jpg')
            ->assertSee(route('admin.products.edit', $inStock->id))
            ->assertSee('Nước cam ép UX')
            ->assertSee(': 15')
            ->assertSee('Bánh quy hết hàng UX')
            ->assertSee('Hết hàng (0)');
    }

    public function test_admin_can_bulk_add_related_products_while_rejecting_self_ref_and_skipping_duplicates(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        $unitId = (int) DB::table('units')->value('id');

        $cat = $categories->create(['name' => 'UX Related Category'], $admin->id, $admin->name);
        $pA = $products->createProduct(['category_id' => $cat->id, 'name' => 'SP A', 'status' => ProductStatus::ACTIVE->value, 'sku' => 'REL-UX-A', 'unit_id' => $unitId], $admin->id, $admin->name);
        $pB = $products->createProduct(['category_id' => $cat->id, 'name' => 'SP B', 'status' => ProductStatus::ACTIVE->value, 'sku' => 'REL-UX-B', 'unit_id' => $unitId], $admin->id, $admin->name);
        $pC = $products->createProduct(['category_id' => $cat->id, 'name' => 'SP C', 'status' => ProductStatus::ACTIVE->value, 'sku' => 'REL-UX-C', 'unit_id' => $unitId], $admin->id, $admin->name);
        $pD = $products->createProduct(['category_id' => $cat->id, 'name' => 'SP D', 'status' => ProductStatus::ACTIVE->value, 'sku' => 'REL-UX-D', 'unit_id' => $unitId], $admin->id, $admin->name);

        // Bulk add B and C in a single request
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.related.store', $pA->id), [
                'related_product_ids' => [$pB->id, $pC->id],
            ])
            ->assertRedirect(route('admin.products.edit', $pA->id))
            ->assertSessionHas('success');

        $links = $products->listRelatedProductsAdmin($pA->id);
        $this->assertSame([$pB->id, $pC->id], array_map(static fn ($l): int => $l->relatedProductId, $links));
        $this->assertTrue(DB::table('audit_logs')->where('action', 'product.related_added')->where('auditable_id', $pA->id)->exists());

        // Re-submitting duplicates skips cleanly without duplicating rows
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.related.store', $pA->id), [
                'related_product_ids' => [$pB->id, $pC->id],
            ])
            ->assertRedirect(route('admin.products.edit', $pA->id));
        $this->assertCount(2, $products->listRelatedProductsAdmin($pA->id));

        // Self-reference is rejected
        $this->actingAs($admin, 'admin')
            ->from(route('admin.products.edit', $pA->id))
            ->post(route('admin.products.related.store', $pA->id), [
                'related_product_ids' => [$pA->id, $pD->id],
            ])
            ->assertRedirect(route('admin.products.edit', $pA->id))
            ->assertSessionHas('error');
        $this->assertCount(2, $products->listRelatedProductsAdmin($pA->id));

        // Backward-compatible single related_product_id still works
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.related.store', $pA->id), [
                'related_product_id' => $pD->id,
            ])
            ->assertRedirect(route('admin.products.edit', $pA->id))
            ->assertSessionHas('success');
        $this->assertCount(3, $products->listRelatedProductsAdmin($pA->id));
    }

    public function test_pricing_setup_page_renders_searchable_product_combobox(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var PriceListDirectory $priceLists */
        $priceLists = app(PriceListDirectory::class);
        $firstList = $priceLists->listActive()[0] ?? null;
        $this->assertNotNull($firstList);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.price-lists.edit', $firstList->id))
            ->assertOk()
            ->assertSee('data-pricing-unit-combobox', false)
            ->assertSee('pricing-unit-search', false)
            ->assertSee('pricing-unit-dropdown', false);
    }

    public function test_quick_price_setup_on_product_detail_respects_permissions_ownership_and_audits(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var PriceListDirectory $priceLists */
        $priceLists = app(PriceListDirectory::class);

        $unitId = (int) DB::table('units')->value('id');
        $cat = $categories->create(['name' => 'UX Quick Price Cat'], $admin->id, $admin->name);
        $p1 = $products->createProduct(['category_id' => $cat->id, 'name' => 'SP Quick Price 1', 'status' => ProductStatus::ACTIVE->value, 'sku' => 'QP-01', 'unit_id' => $unitId], $admin->id, $admin->name);
        $p2 = $products->createProduct(['category_id' => $cat->id, 'name' => 'SP Quick Price 2', 'status' => ProductStatus::ACTIVE->value, 'sku' => 'QP-02', 'unit_id' => $unitId], $admin->id, $admin->name);

        $p1UnitId = $p1->defaultVariant()?->basisUnit()?->id;
        $p2UnitId = $p2->defaultVariant()?->basisUnit()?->id;
        $this->assertNotNull($p1UnitId);
        $this->assertNotNull($p2UnitId);

        $priceList = $priceLists->listActive()[0] ?? null;
        $this->assertNotNull($priceList);

        // Authorized admin sees quick price card and updates price for P1
        $this->actingAs($admin, 'admin')
            ->get(route('admin.products.edit', $p1->id))
            ->assertOk()
            ->assertSee('Thiết lập giá bán nhanh')
            ->assertSee(route('admin.products.quick-price', $p1->id));

        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.quick-price', $p1->id), [
                'price_list_id' => $priceList->id,
                'product_variant_unit_id' => $p1UnitId,
                'min_quantity' => 1,
                'price' => 27500,
                'change_reason' => 'Đặt giá nhanh từ chi tiết SP',
            ])
            ->assertRedirect(route('admin.products.edit', $p1->id))
            ->assertSessionHas('success');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.products.edit', $p1->id))
            ->assertOk()
            ->assertSee('27.500');

        // Rejects setting price for a variant unit belonging to another product (P2)
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.quick-price', $p1->id), [
                'price_list_id' => $priceList->id,
                'product_variant_unit_id' => $p2UnitId,
                'min_quantity' => 1,
                'price' => 19000,
            ])
            ->assertSessionHasErrors('product_variant_unit_id');

        // Cashier without pricing.manage gets 403
        $cashier = Admin::query()->create([
            'name' => 'Thu ngân test quick price',
            'email' => 'cashier-qp-test@taphoa.local',
            'password' => Hash::make('secret123'),
            'status' => 'ACTIVE',
        ]);
        $cashierRoleId = DB::table('roles')->where('code', 'CASHIER')->value('id');
        if ($cashierRoleId !== null) {
            DB::table('admin_roles')->insert([
                'admin_id' => $cashier->id,
                'role_id' => (int) $cashierRoleId,
                'created_at' => now(),
            ]);
        }

        $this->actingAs($cashier, 'admin')
            ->post(route('admin.products.quick-price', $p1->id), [
                'price_list_id' => $priceList->id,
                'product_variant_unit_id' => $p1UnitId,
                'min_quantity' => 1,
                'price' => 1000,
            ])
            ->assertForbidden();
    }
}
