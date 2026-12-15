<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Enums\ProductStatus;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorefrontCategoryPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_storefront_category_page_renders_banner_description_descendant_products_and_excludes_inactive_products(): void
    {
        $mediaDisk = (string) config('filesystems.media_disk', 'public');
        Storage::fake($mediaDisk);
        Storage::disk($mediaDisk)->put('categories/banners/beverages-banner.jpg', 'fake-banner');
        Storage::disk($mediaDisk)->put('categories/soft-drinks-thumb.png', 'fake-thumb');

        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        $unitId = (int) DB::table('units')->value('id');

        $parent = $categories->create([
            'name' => 'Nước giải khát',
            'slug' => 'nuoc-giai-khat',
            'description' => 'Đầy đủ các loại nước ngọt, trà xanh và nước suối chính hãng.',
            'banner_path' => 'categories/banners/beverages-banner.jpg',
            'is_active' => true,
        ], $admin->id, $admin->name);

        $child = $categories->create([
            'parent_id' => $parent->id,
            'name' => 'Nước ngọt có gas',
            'slug' => 'nuoc-ngot-co-gas',
            'image_path' => 'categories/soft-drinks-thumb.png',
            'is_active' => true,
        ], $admin->id, $admin->name);

        $other = $categories->create([
            'name' => 'Gia vị nhà bếp',
            'slug' => 'gia-vi-nha-bep',
            'is_active' => true,
        ], $admin->id, $admin->name);

        $products->createProduct([
            'category_id' => $parent->id,
            'name' => 'Nước suối tinh khiết 500ml',
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'NS-500-ACTIVE',
            'unit_id' => $unitId,
        ], $admin->id, $admin->name);

        $products->createProduct([
            'category_id' => $child->id,
            'name' => 'Nước ngọt Cola 330ml',
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'COLA-330-ACTIVE',
            'unit_id' => $unitId,
        ], $admin->id, $admin->name);

        $products->createProduct([
            'category_id' => $child->id,
            'name' => 'Nước ngọt ngừng bán',
            'status' => ProductStatus::INACTIVE->value,
            'sku' => 'COLA-INACTIVE',
            'unit_id' => $unitId,
        ], $admin->id, $admin->name);

        $products->createProduct([
            'category_id' => $other->id,
            'name' => 'Nước mắm Phú Quốc',
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'NM-PQ-01',
            'unit_id' => $unitId,
        ], $admin->id, $admin->name);

        $this->get(route('categories.show', $parent->slug))
            ->assertOk()
            ->assertSee('Nước giải khát')
            ->assertSee('Đầy đủ các loại nước ngọt, trà xanh và nước suối chính hãng.')
            ->assertSee('beverages-banner.jpg')
            ->assertSee('Nước ngọt có gas')
            ->assertSee(route('categories.show', $child->slug))
            ->assertSee('Nước suối tinh khiết 500ml')
            ->assertSee('Nước ngọt Cola 330ml')
            ->assertDontSee('Nước ngọt ngừng bán')
            ->assertDontSee('Nước mắm Phú Quốc');
    }

    public function test_storefront_category_page_handles_missing_media_gracefully_and_404s_for_inactive_or_unknown(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);

        $plain = $categories->create([
            'name' => 'Hàng tiêu dùng',
            'slug' => 'hang-tieu-dung',
            'is_active' => true,
        ], $admin->id, $admin->name);

        $inactive = $categories->create([
            'name' => 'Danh mục tạm ẩn',
            'slug' => 'danh-muc-tam-an',
            'is_active' => false,
        ], $admin->id, $admin->name);

        $this->get(route('categories.show', $plain->slug))
            ->assertOk()
            ->assertSee('Hàng tiêu dùng')
            ->assertSee('category-hero--plain')
            ->assertDontSee('category-hero__banner')
            ->assertDontSee('category-hero__desc');

        $this->get(route('categories.show', $inactive->slug))->assertNotFound();
        $this->get(route('categories.show', 'khong-ton-tai-slug'))->assertNotFound();
    }

    public function test_homepage_renders_category_thumbnails_and_links_to_dedicated_category_pages(): void
    {
        $mediaDisk = (string) config('filesystems.media_disk', 'public');
        Storage::fake($mediaDisk);
        Storage::disk($mediaDisk)->put('categories/milk-thumb.png', 'fake-thumb');

        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);

        $withThumb = $categories->create([
            'name' => 'Sữa & Chế phẩm sữa',
            'slug' => 'sua-che-pham-sua',
            'image_path' => 'categories/milk-thumb.png',
            'is_active' => true,
            'is_featured' => true,
            'featured_sort_order' => 1,
        ], $admin->id, $admin->name);

        $withoutThumb = $categories->create([
            'name' => 'Mì gói & Thực phẩm khô',
            'slug' => 'mi-goi-thuc-pham-kho',
            'is_active' => true,
            'is_featured' => true,
            'featured_sort_order' => 2,
        ], $admin->id, $admin->name);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('categories.show', $withThumb->slug))
            ->assertSee('milk-thumb.png')
            ->assertSee(route('categories.show', $withoutThumb->slug))
            ->assertSee('Mì gói &amp; Thực phẩm khô', false);
    }
}
