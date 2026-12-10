<?php

namespace Tests\Feature\Catalog;

use App\Modules\Admin\Models\Admin;
use App\Modules\Brand\Contracts\BrandCatalog;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\AttributeCatalog;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Enums\ProductStatus;
use App\Modules\Product\Enums\ProductType;
use App\Modules\Sales\Contracts\StorefrontCatalogQuery;
use App\Shared\Exceptions\BusinessException;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_category_hierarchy_and_brand_crud(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.categories.store'), [
                'name' => 'Đồ uống',
                'is_active' => '1',
                'is_featured' => '1',
                'sort_order' => 1,
            ])
            ->assertRedirect(route('admin.categories.index'));

        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        $parent = $categories->findBySlug('do-uong');
        $this->assertNotNull($parent);
        $this->assertSame(0, $parent->depth);

        $child = $categories->create([
            'parent_id' => $parent->id,
            'name' => 'Nước ngọt',
            'is_active' => true,
        ], $admin->id, $admin->name);

        $this->assertSame(1, $child->depth);
        $this->assertSame('/'.$parent->id.'/', $child->path);
        $this->assertEqualsCanonicalizing([$parent->id, $child->id], $categories->selfAndDescendantIds($parent->id));

        // Cannot set child as parent of parent (cycle guard)
        $this->expectException(BusinessException::class);
        $categories->update($parent->id, ['parent_id' => $child->id, 'name' => 'Đồ uống']);
    }

    public function test_product_crud_creates_default_variant_and_supports_filtering(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var BrandCatalog $brands */
        $brands = app(BrandCatalog::class);

        $cat = $categories->create(['name' => 'Bánh kẹo'], $admin->id, $admin->name);
        $brand = $brands->create(['name' => 'Kinh Đô'], $admin->id, $admin->name);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.store'), [
                'name' => 'Bánh quy bơ Kinh Đô',
                'category_id' => $cat->id,
                'brand_id' => $brand->id,
                'product_type' => 'SIMPLE',
                'sku' => 'KD-001',
                'barcode' => '8934680000012',
                'status' => 'ACTIVE',
                'is_featured' => '1',
            ])
            ->assertRedirect();

        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        $list = $products->listAdmin(['q' => '8934680000012']);
        $this->assertCount(1, $list);

        $product = $list[0];
        $this->assertSame(ProductType::SIMPLE, $product->productType);
        $this->assertSame(ProductStatus::ACTIVE, $product->status);
        $this->assertCount(1, $product->variants);
        $this->assertTrue($product->variants[0]->isDefault);
        $this->assertSame('KD-001', $product->variants[0]->sku);
        $this->assertSame(['8934680000012'], $product->variants[0]->basisUnit()?->barcodes);

        // Cannot delete the sole variant of a product
        $this->expectException(BusinessException::class);
        $products->deleteVariant($product->id, $product->variants[0]->id, $admin->id, $admin->name);
    }

    public function test_dynamic_attributes_and_variant_generation_and_storefront_catalog_foundation(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var AttributeCatalog $attributes */
        $attributes = app(AttributeCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);

        $cat = $categories->create(['name' => 'Sữa & Nước giải khát'], $admin->id, $admin->name);
        $flavor = $attributes->createAttribute(['name' => 'Hương vị', 'is_variant_defining' => true]);
        $strawberry = $attributes->addValue($flavor->id, 'Dâu');
        $chocolate = $attributes->addValue($flavor->id, 'Socola');

        $size = $attributes->createAttribute(['name' => 'Dung tích', 'is_variant_defining' => true]);
        $small = $attributes->addValue($size->id, '180ml');
        $large = $attributes->addValue($size->id, '1L');

        $product = $products->createProduct([
            'name' => 'Sữa tươi tiệt trùng',
            'category_id' => $cat->id,
            'product_type' => 'VARIABLE',
            'sku' => 'SUA-DEF',
            'status' => 'ACTIVE',
        ], $admin->id, $admin->name);

        $generated = $products->generateVariants($product->id, [
            $flavor->id => [$strawberry->id, $chocolate->id],
            $size->id => [$small->id, $large->id],
        ], null, $admin->id, $admin->name);

        $this->assertCount(4, $generated);

        // Assign price to default variant unit & check StorefrontCatalogQuery
        $retailList = PriceList::query()->where('code', PriceList::CODE_RETAIL)->sole();
        $defaultUnitId = $product->defaultVariant()?->basisUnit()?->id;
        $this->assertNotNull($defaultUnitId);

        /** @var PriceListDirectory $pricing */
        $pricing = app(PriceListDirectory::class);
        $pricing->setPrice($retailList->id, $defaultUnitId, 1, 12000);

        /** @var StorefrontCatalogQuery $storefront */
        $storefront = app(StorefrontCatalogQuery::class);
        $cards = $storefront->listProducts(['category_id' => $cat->id]);
        $this->assertCount(1, $cards);
        $this->assertTrue($cards[0]->price->found);
        $this->assertSame(12000, $cards[0]->price->unitPrice?->amount());

        $detail = $storefront->findProductBySlug($product->slug);
        $this->assertNotNull($detail);
        $this->assertTrue($detail->unitPrices[$defaultUnitId]->found);
    }
}
