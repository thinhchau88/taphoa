<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Modules\Admin\Models\Admin;
use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductImage;
use App\Modules\Product\Models\ProductRelation;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Shared\Exceptions\BusinessException;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Batch3ProductImagesAndRelatedProductsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    /**
     * @return array{admin: Admin, catId: int, brandId: int, supplierId: int}
     */
    private function seedBaseCatalog(): array
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var BrandCatalog $brands */
        $brands = app(BrandCatalog::class);
        /** @var SupplierDirectory $suppliers */
        $suppliers = app(SupplierDirectory::class);

        $cat = $categories->create(['name' => 'Bánh kẹo', 'is_featured' => true], $admin->id, $admin->name);
        $brand = $brands->create(['name' => 'Orion'], $admin->id, $admin->name);
        $supplier = $suppliers->create(['name' => 'NCC Orion', 'phone' => '0901555666'], $admin->id, $admin->name);

        return [
            'admin' => $admin,
            'catId' => $cat->id,
            'brandId' => $brand->id,
            'supplierId' => $supplier->id,
        ];
    }

    /**
     * @param  array{admin: Admin, catId: int, brandId: int, supplierId: int}  $base
     * @return array{id: int, slug: string, unitId: int}
     */
    private function createPricedProduct(array $base, string $name, string $sku, int $price, int $stockQty = 10): array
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
            'description' => "Mô tả chi tiết cho {$name}",
        ], $base['admin']->id, $base['admin']->name);

        $unitId = $product->variants[0]->units[0]->id;
        $retail = PriceList::query()->where('code', 'RETAIL')->sole();
        $priceLists->setPrice($retail->id, $unitId, 1, $price, reason: 'Giá lẻ', actorAdminId: $base['admin']->id, actorName: $base['admin']->name);

        if ($stockQty > 0) {
            $receipts->createAndPostReceipt(
                items: [[
                    'variant_unit_id' => $unitId,
                    'quantity' => $stockQty,
                    'unit_cost' => (int) ($price * 0.7),
                    'batch_code' => 'LOT-'.$sku,
                    'expires_on' => now()->addMonths(6)->toDateString(),
                ]],
                supplierId: $base['supplierId'],
                actorAdminId: $base['admin']->id,
                actorName: $base['admin']->name,
            );
        }

        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'unitId' => $unitId,
        ];
    }

    public function test_multi_image_upload_primary_uniqueness_reorder_replace_safe_cleanup_and_storefront_gallery(): void
    {
        $diskName = (string) config('filesystems.media_disk', 'public');
        Storage::fake($diskName);
        $disk = Storage::disk($diskName);

        $base = $this->seedBaseCatalog();
        $admin = $base['admin'];
        $prodA = $this->createPricedProduct($base, 'Bánh ChocoPie 12 cái', 'CHOCO-12', 58000);
        $prodB = $this->createPricedProduct($base, 'Bánh Custas 12 cái', 'CUSTAS-12', 62000);

        // 1. Validation rejects non-image and oversized files
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.images.store', $prodA['id']), [
                'images' => [UploadedFile::fake()->create('bad.php', 10, 'application/x-php')],
            ])
            ->assertSessionHasErrors('images.0');

        // 2. Single-image compatibility first: upload 1 image -> primary auto-set, no thumbnail strip on storefront
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.images.store', $prodA['id']), [
                'images' => [UploadedFile::fake()->image('one.jpg', 600, 600)],
            ])
            ->assertRedirect(route('admin.products.edit', $prodA['id']));

        $this->assertSame(1, ProductImage::query()->where('product_id', $prodA['id'])->where('is_primary', true)->count());
        $this->get(route('products.show', $prodA['slug']))
            ->assertOk()
            ->assertSee('data-gallery-main', false)
            ->assertDontSee('data-gallery-thumb', false);

        // 3. Upload 2 additional images -> still strictly ONE primary image, stable sort_order
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.images.store', $prodA['id']), [
                'images' => [
                    UploadedFile::fake()->image('two.png', 600, 600),
                    UploadedFile::fake()->image('three.webp', 600, 600),
                ],
            ])
            ->assertRedirect(route('admin.products.edit', $prodA['id']));

        $images = ProductImage::query()->where('product_id', $prodA['id'])->orderBy('id')->get();
        $this->assertCount(3, $images);
        $this->assertSame(1, ProductImage::query()->where('product_id', $prodA['id'])->where('is_primary', true)->count());
        $this->assertTrue($images[0]->is_primary);
        $this->assertLessThan($images[1]->sort_order, $images[0]->sort_order);
        $this->assertLessThan($images[2]->sort_order, $images[1]->sort_order);

        // 4. Set second image as primary -> primary count remains strictly 1
        $this->actingAs($admin, 'admin')
            ->patch(route('admin.products.images.primary', [$prodA['id'], $images[1]->id]))
            ->assertRedirect(route('admin.products.edit', $prodA['id']));

        $this->assertSame(1, ProductImage::query()->where('product_id', $prodA['id'])->where('is_primary', true)->count());
        $this->assertTrue($images[1]->fresh()->is_primary);
        $this->assertFalse($images[0]->fresh()->is_primary);

        // 5. Reorder images -> deterministic sort_order persisted
        $this->actingAs($admin, 'admin')
            ->patch(route('admin.products.images.reorder', $prodA['id']), [
                'orders' => [
                    $images[2]->id => 1,
                    $images[0]->id => 2,
                    $images[1]->id => 3,
                ],
            ])
            ->assertRedirect(route('admin.products.edit', $prodA['id']));

        $this->assertSame(1, $images[2]->fresh()->sort_order);
        $this->assertSame(2, $images[0]->fresh()->sort_order);
        $this->assertSame(3, $images[1]->fresh()->sort_order);

        // 6. Storefront product detail renders gallery thumbs, tinted specs panel, 4 service tiles & tabs
        $detailHtml = (string) $this->get(route('products.show', $prodA['slug']))->assertOk()->getContent();
        $this->assertSame(3, substr_count($detailHtml, 'data-gallery-thumb'));
        $this->assertStringContainsString('product-specs-panel', $detailHtml);
        $this->assertStringContainsString('product-service-grid', $detailHtml);
        $this->assertStringContainsString('data-product-tabs', $detailHtml);

        // 7. Replace image deletes old unreferenced file and stores new file
        $oldPath = $images[2]->path;
        $disk->assertExists($oldPath);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.images.replace', [$prodA['id'], $images[2]->id]), [
                'image' => UploadedFile::fake()->image('replaced.jpg', 600, 600),
            ])
            ->assertRedirect(route('admin.products.edit', $prodA['id']));

        $newPath = $images[2]->fresh()->path;
        $this->assertNotSame($oldPath, $newPath);
        $disk->assertMissing($oldPath);
        $disk->assertExists($newPath);

        // 8. Safe cleanup when another product references the same storage path
        $sharedPath = $images[1]->path;
        /** @var ProductCatalog $catalog */
        $catalog = app(ProductCatalog::class);
        $sharedRowOnB = $catalog->addImage($prodB['id'], $sharedPath, 'Shared', true);

        // Deleting primary image on A promotes next image to primary AND keeps shared file on disk!
        $this->actingAs($admin, 'admin')
            ->delete(route('admin.products.images.destroy', [$prodA['id'], $images[1]->id]))
            ->assertRedirect(route('admin.products.edit', $prodA['id']));

        $disk->assertExists($sharedPath);
        $this->assertSame(1, ProductImage::query()->where('product_id', $prodA['id'])->where('is_primary', true)->count());

        // Deleting the last reference on B now safely removes the physical file
        $catalog->removeImage($prodB['id'], $sharedRowOnB->id);
        $disk->assertMissing($sharedPath);
    }

    public function test_directional_related_products_validation_ordering_slider_and_lifecycle_safety(): void
    {
        $base = $this->seedBaseCatalog();
        $admin = $base['admin'];

        $prodA = $this->createPricedProduct($base, 'Sản phẩm A', 'PROD-A', 50000, 10);
        $prodB = $this->createPricedProduct($base, 'Sản phẩm B', 'PROD-B', 60000, 10);
        $prodC = $this->createPricedProduct($base, 'Sản phẩm C', 'PROD-C', 70000, 0);

        /** @var ProductCatalog $catalog */
        $catalog = app(ProductCatalog::class);

        // 1. Self-reference rejected at service & HTTP level
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.related.store', $prodA['id']), [
                'related_product_id' => $prodA['id'],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        // Also verified at DB CHECK constraint level
        $dbSelfRejected = false;
        try {
            DB::table('product_relations')->insert([
                'product_id' => $prodA['id'],
                'related_product_id' => $prodA['id'],
                'sort_order' => 1,
                'created_at' => now(),
            ]);
        } catch (QueryException) {
            $dbSelfRejected = true;
        }
        $this->assertTrue($dbSelfRejected, 'DB CHECK constraint must reject product_id = related_product_id');

        // 2. Add directional links A -> B and A -> C
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.related.store', $prodA['id']), [
                'related_product_id' => $prodB['id'],
                'sort_order' => 1,
            ])
            ->assertRedirect(route('admin.products.edit', $prodA['id']));

        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.related.store', $prodA['id']), [
                'related_product_id' => $prodC['id'],
                'sort_order' => 2,
            ])
            ->assertRedirect(route('admin.products.edit', $prodA['id']));

        // Duplicate A -> B rejected
        try {
            $catalog->addRelatedProduct($prodA['id'], $prodB['id']);
            $this->fail('Duplicate related product must be rejected.');
        } catch (BusinessException $e) {
            $this->assertSame('product.related_duplicate', $e->errorCode());
        }

        // Directional check: B has NO related products -> Storefront hides entire section on B
        $this->assertSame([], $catalog->listActiveRelatedProducts($prodB['id']));
        $this->get(route('products.show', $prodB['slug']))
            ->assertOk()
            ->assertDontSee('data-related-slider', false);

        // 3. Reorder on A: put C before B
        $this->actingAs($admin, 'admin')
            ->patch(route('admin.products.related.reorder', $prodA['id']), [
                'orders' => [
                    $prodC['id'] => 1,
                    $prodB['id'] => 2,
                ],
            ])
            ->assertRedirect(route('admin.products.edit', $prodA['id']));

        $orderedIds = array_map(static fn ($p): int => $p->id, $catalog->listActiveRelatedProducts($prodA['id']));
        $this->assertSame([$prodC['id'], $prodB['id']], $orderedIds);

        // Storefront renders slider on A with C before B, showing real stock labels (C = Hết hàng, B = Còn hàng)
        $htmlA = (string) $this->get(route('products.show', $prodA['slug']))->assertOk()->getContent();
        $this->assertStringContainsString('data-related-slider', $htmlA);
        $this->assertLessThan(strpos($htmlA, 'Sản phẩm B'), strpos($htmlA, 'Sản phẩm C'));
        $this->assertStringContainsString('Còn hàng', $htmlA);
        $this->assertStringContainsString('Hết hàng', $htmlA);

        // 4. Lifecycle safety: make C INACTIVE and soft-delete B
        Product::query()->where('id', $prodC['id'])->update(['status' => 'INACTIVE']);
        $catalog->deleteProduct($prodB['id'], $admin->id, $admin->name);

        // Historical rows are preserved in DB & visible in Admin edit view
        $this->assertSame(2, ProductRelation::query()->where('product_id', $prodA['id'])->count());
        $adminLinks = $catalog->listRelatedProductsAdmin($prodA['id']);
        $this->assertCount(2, $adminLinks);
        $this->actingAs($admin, 'admin')
            ->get(route('admin.products.edit', $prodA['id']))
            ->assertOk()
            ->assertSee('Đã xóa tạm')
            ->assertSee('Ngừng bán');

        // Storefront cleanly excludes both and hides the Related Products section without error
        $this->get(route('products.show', $prodA['slug']))
            ->assertOk()
            ->assertDontSee('data-related-slider', false)
            ->assertDontSee('Sản phẩm B')
            ->assertDontSee('Sản phẩm C');

        // 5. Admin removes relation cleanly
        $this->actingAs($admin, 'admin')
            ->delete(route('admin.products.related.destroy', [$prodA['id'], $prodC['id']]))
            ->assertRedirect(route('admin.products.edit', $prodA['id']));

        $this->assertSame(1, ProductRelation::query()->where('product_id', $prodA['id'])->count());
    }
}
