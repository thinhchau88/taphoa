<?php

declare(strict_types=1);

namespace Tests\Feature\Product;

use App\Modules\Admin\Models\Admin;
use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Models\Unit;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Shared\Exceptions\BusinessException;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BatchSC1VariantUnitManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_admin_can_add_update_and_add_barcodes_for_multi_packaging_units_and_storefront_shows_them(): void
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

        $cat = $categories->create(['name' => 'Đồ uống SC1', 'is_featured' => true], $admin->id, $admin->name);
        $brand = $brands->create(['name' => 'PepsiCo SC1'], $admin->id, $admin->name);

        $chaiUnit = Unit::query()->where('code', 'CHAI')->sole();
        $locUnit = Unit::query()->where('code', 'LOC')->sole();
        $thungUnit = Unit::query()->where('code', 'THUNG24')->sole();

        $product = $products->createProduct([
            'name' => 'Nước ngọt SC1 330ml',
            'category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_type' => 'SIMPLE',
            'sku' => 'SC1-PEPSI-330',
            'unit_id' => $chaiUnit->id,
            'status' => 'ACTIVE',
        ], $admin->id, $admin->name);

        $variant = $product->variants[0];
        $basisUnit = $variant->units[0];
        $this->assertTrue($basisUnit->isBasis);
        $this->assertSame(1, $basisUnit->conversionFactor);

        // Edit page renders Packaging Units card
        $this->actingAs($admin, 'admin')
            ->get(route('admin.products.edit', $product->id))
            ->assertOk()
            ->assertSee('Đơn vị tính & Đóng gói bán hàng')
            ->assertSee('Đơn vị cơ sở');

        // Add Thùng 24 (x24) via Admin HTTP endpoint
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.variants.units.store', [$product->id, $variant->id]), [
                'unit_id' => $thungUnit->id,
                'conversion_factor' => 24,
                'sku' => 'SC1-PEPSI-THUNG24',
                'barcode' => '8930001112224',
                'is_sellable_online' => '1',
                'is_sellable_pos' => '1',
                'is_purchasable' => '1',
            ])
            ->assertRedirect(route('admin.products.edit', $product->id))
            ->assertSessionHas('success');

        // Add Lốc 6 (x6) via Admin HTTP endpoint
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.variants.units.store', [$product->id, $variant->id]), [
                'unit_id' => $locUnit->id,
                'conversion_factor' => 6,
                'sku' => 'SC1-PEPSI-LOC6',
                'is_sellable_online' => '1',
                'is_sellable_pos' => '1',
                'is_purchasable' => '0',
            ])
            ->assertRedirect(route('admin.products.edit', $product->id))
            ->assertSessionHas('success');

        // Duplicate unit on same variant rejected
        $this->actingAs($admin, 'admin')
            ->from(route('admin.products.edit', $product->id))
            ->post(route('admin.products.variants.units.store', [$product->id, $variant->id]), [
                'unit_id' => $thungUnit->id,
                'conversion_factor' => 24,
            ])
            ->assertRedirect(route('admin.products.edit', $product->id))
            ->assertSessionHas('error');

        $units = $products->listUnitsByVariant($variant->id);
        $this->assertCount(3, $units);
        $locVariantUnit = collect($units)->firstWhere('unitCode', 'LOC');
        $thungVariantUnit = collect($units)->firstWhere('unitCode', 'THUNG24');
        $this->assertNotNull($locVariantUnit);
        $this->assertNotNull($thungVariantUnit);
        $this->assertSame(24, $thungVariantUnit->conversionFactor);
        $this->assertSame(['8930001112224'], $thungVariantUnit->barcodes);

        // Before any stock/order history, Lốc conversion_factor can still be updated (6 -> 4)
        $this->actingAs($admin, 'admin')
            ->patch(route('admin.products.units.update', [$product->id, $locVariantUnit->id]), [
                'conversion_factor' => 4,
                'sku' => 'SC1-PEPSI-LOC4',
                'is_sellable_online' => '1',
                'is_sellable_pos' => '1',
                'is_purchasable' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.products.edit', $product->id))
            ->assertSessionHas('success');

        $refreshedLoc = collect($products->listUnitsByVariant($variant->id))->firstWhere('id', $locVariantUnit->id);
        $this->assertNotNull($refreshedLoc);
        $this->assertSame(4, $refreshedLoc->conversionFactor);
        $this->assertSame('SC1-PEPSI-LOC4', $refreshedLoc->sku);

        // Add extra barcode to Thùng 24
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.units.barcodes.store', [$product->id, $thungVariantUnit->id]), [
                'barcode' => '8930001119999',
            ])
            ->assertRedirect(route('admin.products.edit', $product->id))
            ->assertSessionHas('success');

        $foundByBarcode = $products->findByBarcode('8930001119999');
        $this->assertNotNull($foundByBarcode);
        $this->assertSame($thungVariantUnit->id, $foundByBarcode->variantUnitId);

        // Audit logs recorded
        $this->assertTrue(DB::table('audit_logs')->where('action', 'variant_unit.created')->exists());
        $this->assertTrue(DB::table('audit_logs')->where('action', 'variant_unit.updated')->exists());
        $this->assertTrue(DB::table('audit_logs')->where('action', 'variant_unit.barcode_added')->exists());

        // Set prices on both Chai and Thùng 24 and verify storefront product detail shows both units
        $retail = PriceList::query()->where('code', 'RETAIL')->sole();
        $priceLists->setPrice($retail->id, $basisUnit->id, 1, 10000, reason: 'Giá chai', actorAdminId: $admin->id, actorName: $admin->name);
        $priceLists->setPrice($retail->id, $thungVariantUnit->id, 1, 220000, reason: 'Giá thùng', actorAdminId: $admin->id, actorName: $admin->name);

        $this->get(route('products.show', $product->slug))
            ->assertOk()
            ->assertSee('Chai')
            ->assertSee('Thùng 24')
            ->assertSee('220.000');
    }

    public function test_conversion_factor_locks_after_inventory_history_basis_is_immutable_and_last_active_unit_cannot_be_disabled(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var SupplierDirectory $suppliers */
        $suppliers = app(SupplierDirectory::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);

        $cat = $categories->create(['name' => 'Bia SC1'], $admin->id, $admin->name);
        $supplier = $suppliers->create(['name' => 'NCC Bia SC1', 'phone' => '0909888777'], $admin->id, $admin->name);

        $lonUnit = Unit::query()->where('code', 'LON')->sole();
        $thungUnit = Unit::query()->where('code', 'THUNG24')->sole();

        $product = $products->createProduct([
            'name' => 'Bia Tiger SC1 330ml',
            'category_id' => $cat->id,
            'product_type' => 'SIMPLE',
            'sku' => 'SC1-TIGER-330',
            'unit_id' => $lonUnit->id,
            'status' => 'ACTIVE',
        ], $admin->id, $admin->name);

        $otherProduct = $products->createProduct([
            'name' => 'Sản phẩm khác SC1',
            'category_id' => $cat->id,
            'product_type' => 'SIMPLE',
            'sku' => 'SC1-OTHER',
            'unit_id' => $lonUnit->id,
            'status' => 'ACTIVE',
        ], $admin->id, $admin->name);

        $variant = $product->variants[0];
        $basisUnit = $variant->units[0];

        $thungVariantUnit = $products->addVariantUnit($variant->id, [
            'product_id' => $product->id,
            'unit_id' => $thungUnit->id,
            'conversion_factor' => 24,
            'sku' => 'SC1-TIGER-THUNG24',
        ], $admin->id, $admin->name);

        // Basis unit factor cannot be changed from 1
        try {
            $products->updateVariantUnit($product->id, $basisUnit->id, [
                'conversion_factor' => 2,
                'is_active' => true,
            ], $admin->id, $admin->name);
            $this->fail('Expected BusinessException when changing basis conversion factor.');
        } catch (BusinessException $e) {
            $this->assertSame('variant_unit.basis_factor_fixed', $e->errorCode());
        }

        // Cross-product unit update rejected
        try {
            $products->updateVariantUnit($otherProduct->id, $thungVariantUnit->id, [
                'is_active' => false,
            ], $admin->id, $admin->name);
            $this->fail('Expected BusinessException for cross-product unit update.');
        } catch (BusinessException $e) {
            $this->assertSame('variant_unit.not_found', $e->errorCode());
        }

        // Before receipt, Thùng 24 is not locked
        $this->assertFalse($products->variantUnitHasHistory($thungVariantUnit->id));
        $this->assertNotContains($thungVariantUnit->id, $products->listLockedUnitIdsForProduct($product->id));

        // Receive 5 Thùng 24 into inventory
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $thungVariantUnit->id,
                'quantity' => 5,
                'unit_cost' => 360000,
                'batch_code' => 'LOT-SC1-01',
                'expires_on' => now()->addMonths(8)->toDateString(),
            ]],
            supplierId: $supplier->id,
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        // After receipt, Thùng 24 has history and conversion_factor is locked
        $this->assertTrue($products->variantUnitHasHistory($thungVariantUnit->id));
        $this->assertContains($thungVariantUnit->id, $products->listLockedUnitIdsForProduct($product->id));

        $this->actingAs($admin, 'admin')
            ->get(route('admin.products.edit', $product->id))
            ->assertOk()
            ->assertSee('Đã khóa hệ số');

        // Attempting to change factor via HTTP PATCH fails with error flash
        $this->actingAs($admin, 'admin')
            ->from(route('admin.products.edit', $product->id))
            ->patch(route('admin.products.units.update', [$product->id, $thungVariantUnit->id]), [
                'conversion_factor' => 20,
                'is_sellable_online' => '1',
                'is_sellable_pos' => '1',
                'is_purchasable' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.products.edit', $product->id))
            ->assertSessionHas('error');

        // Deactivating Thùng 24 IS allowed even with history (while basis Lon remains active)
        $updated = $products->updateVariantUnit($product->id, $thungVariantUnit->id, [
            'is_active' => false,
            'is_sellable_online' => false,
        ], $admin->id, $admin->name);
        $this->assertFalse($updated->isActive);
        $this->assertSame(24, $updated->conversionFactor);

        // Now basis Lon is the sole active unit -> deactivating it must be blocked
        try {
            $products->updateVariantUnit($product->id, $basisUnit->id, [
                'is_active' => false,
            ], $admin->id, $admin->name);
            $this->fail('Expected BusinessException when disabling the last active unit of a variant.');
        } catch (BusinessException $e) {
            $this->assertSame('variant_unit.last_active_unit', $e->errorCode());
        }
    }
}
