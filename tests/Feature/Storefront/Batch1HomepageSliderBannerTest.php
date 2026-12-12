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
use App\Modules\Slider\Models\Banner;
use App\Modules\Slider\Models\Slider;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use Database\Seeders\BannerDemoSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Batch1HomepageSliderBannerTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_homepage_renders_single_image_only_slider_with_10s_autoslide_and_internal_links(): void
    {
        Slider::query()->delete();

        Slider::query()->create([
            'title' => 'Slide Khuyen Mai 1',
            'subtitle' => 'Hidden overlay subtitle',
            'button_text' => 'Hidden CTA',
            'image_path' => 'sliders/test-slide-1.jpg',
            'link_url' => '/san-pham',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        Slider::query()->create([
            'title' => 'Slide Khuyen Mai 2',
            'image_path' => 'sliders/test-slide-2.jpg',
            'link_url' => '/khuyen-mai',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        Slider::query()->create([
            'title' => 'Slide Inactive',
            'image_path' => 'sliders/test-slide-3.jpg',
            'link_url' => '/inactive',
            'sort_order' => 3,
            'is_active' => false,
        ]);

        $response = $this->get(route('home'))->assertOk();
        $html = (string) $response->getContent();

        // Exactly ONE top slider component on homepage
        $this->assertSame(1, substr_count($html, 'data-hero-slider'));
        $response->assertSee('data-autoslide-ms="10000"', false);

        // Two active slides rendered with internal relative hrefs and images
        $this->assertSame(2, substr_count($html, 'class="hero-slider__slide'));
        $response->assertSee('href="/san-pham"', false);
        $response->assertSee('href="/khuyen-mai"', false);
        $response->assertSee('alt="Slide Khuyen Mai 1"', false);
        $response->assertSee('alt="Slide Khuyen Mai 2"', false);

        // Image-only slides: subtitle and button_text are NOT rendered as overlays
        $response->assertDontSee('Hidden overlay subtitle');
        $response->assertDontSee('Hidden CTA');
        $response->assertDontSee('Slide Inactive');
    }

    public function test_admin_slider_crud_and_internal_relative_url_validation(): void
    {
        Storage::fake(config('filesystems.media_disk', 'public'));
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();

        // Reject unsafe URLs (javascript:, data:, ftp:, protocol-relative //host, whitespace)
        foreach (['//evil.example/x', 'javascript:alert(1)', 'data:text/html,x', 'ftp://evil.example'] as $badUrl) {
            $this->actingAs($admin, 'admin')
                ->post(route('admin.sliders.store'), [
                    'title' => 'Bad URL Slide',
                    'link_url' => $badUrl,
                    'sort_order' => 1,
                    'is_active' => 1,
                ])
                ->assertSessionHasErrors('link_url');
        }

        // Create slider with valid internal relative URL and uploaded image
        $file = UploadedFile::fake()->image('hero-1.jpg', 1200, 380);
        $this->actingAs($admin, 'admin')
            ->post(route('admin.sliders.store'), [
                'title' => 'Hero Slide Uploaded',
                'link_url' => '/san-pham?sort=featured',
                'sort_order' => 5,
                'is_active' => 1,
                'image' => $file,
            ])
            ->assertRedirect(route('admin.sliders.index'));

        $slider = Slider::query()->where('title', 'Hero Slide Uploaded')->sole();
        $this->assertSame('/san-pham?sort=featured', $slider->link_url);
        $this->assertNotNull($slider->image_path);
        Storage::disk(config('filesystems.media_disk', 'public'))->assertExists($slider->image_path);

        // Update sort order and deactivate
        $this->actingAs($admin, 'admin')
            ->put(route('admin.sliders.update', $slider->id), [
                'title' => 'Hero Slide Updated',
                'link_url' => '/khuyen-mai',
                'sort_order' => 2,
                'is_active' => 0,
            ])
            ->assertRedirect(route('admin.sliders.index'));

        $slider->refresh();
        $this->assertSame('Hero Slide Updated', $slider->title);
        $this->assertSame('/khuyen-mai', $slider->link_url);
        $this->assertSame(2, $slider->sort_order);
        $this->assertFalse($slider->is_active);

        // Delete slide
        $this->actingAs($admin, 'admin')
            ->delete(route('admin.sliders.destroy', $slider->id))
            ->assertRedirect(route('admin.sliders.index'));

        $this->assertDatabaseMissing('sliders', ['id' => $slider->id]);
    }

    public function test_banner_demo_seeder_is_idempotent_and_preserves_admin_edits(): void
    {
        Storage::fake(config('filesystems.media_disk', 'public'));

        $this->seed(BannerDemoSeeder::class);

        $firstCount = Banner::query()->count();
        $this->assertSame(4, $firstCount); // 3 HOME_TILE + 1 HOME_WIDE

        $firstBanner = Banner::query()->where('position', 'HOME_TILE')->orderBy('sort_order')->firstOrFail();
        $firstBanner->update(['title' => 'Banner Admin Da Chinh Sua']);

        // Running seeder a second time must not duplicate or overwrite Admin edits
        $this->seed(BannerDemoSeeder::class);

        $this->assertSame($firstCount, Banner::query()->count());
        $this->assertSame('Banner Admin Da Chinh Sua', $firstBanner->fresh()->title);

        // Homepage renders both HOME_TILE and HOME_WIDE banners
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Banner Admin Da Chinh Sua')
            ->assertSee('class="banner-tiles"', false)
            ->assertSee('class="banner-wide"', false);
    }

    public function test_reusable_product_card_renders_without_faked_batch2_to_5_badges(): void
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

        $cat = $categories->create(['name' => 'Đồ uống', 'is_featured' => true], $admin->id, $admin->name);
        $brand = $brands->create(['name' => 'Pepsi'], $admin->id, $admin->name);
        $product = $products->createProduct([
            'name' => 'Nước ngọt Pepsi 330ml',
            'category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_type' => 'SIMPLE',
            'sku' => 'PEP-330',
            'status' => 'ACTIVE',
            'is_featured' => true,
        ], $admin->id, $admin->name);

        $unitId = $product->variants[0]->units[0]->id;
        $retailList = PriceList::query()->where('code', 'RETAIL')->sole();
        $priceLists->setPrice($retailList->id, $unitId, 1, 12000, reason: 'Giá lẻ', actorAdminId: $admin->id, actorName: $admin->name);

        /** @var SupplierDirectory $suppliers */
        $suppliers = app(SupplierDirectory::class);
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        $supplier = $suppliers->create(['name' => 'NCC Pepsi Test', 'phone' => '0909888777'], $admin->id, $admin->name);
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $unitId,
                'quantity' => 20,
                'unit_cost' => 8000,
                'batch_code' => 'BATCH-PEP-1',
                'expires_on' => now()->addMonths(6)->toDateString(),
            ]],
            supplierId: $supplier->id,
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        foreach ([route('home'), route('products.index')] as $url) {
            $response = $this->get($url)->assertOk();
            $response->assertSee('Nước ngọt Pepsi 330ml');
            $response->assertSee('class="product-card"', false);
            $response->assertSee('product-card__add-btn', false);
            // Real stock badge (Batch 2) and wishlist toggle (Batch 5) are wired; no active discount -> no fake discount badge.
            $response->assertSee('product-card__stock', false);
            $response->assertSee('Còn hàng');
            $response->assertSee('product-card__wishlist', false);
            $response->assertDontSee('product-card__discount', false);
        }
    }
}
