<?php

declare(strict_types=1);

namespace Tests\Feature\Content;

use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Role\Models\Permission;
use App\Modules\Role\Models\Role;
use App\Modules\Slider\Models\Banner;
use App\Modules\Slider\Models\Slider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    private function superAdmin(): Admin
    {
        return Admin::query()->where('email', 'admin@taphoa.local')->sole();
    }

    /** @param  list<string>  $permissions */
    private function adminWith(array $permissions, string $email): Admin
    {
        $admin = Admin::query()->create([
            'name' => 'Nhân viên', 'email' => $email, 'password' => 'Secret123',
            'is_super_admin' => false, 'status' => AdminStatus::ACTIVE,
        ]);
        $role = Role::query()->create(['code' => 'T_'.strtoupper(substr(md5($email), 0, 8)), 'name' => 'Test', 'is_system' => false]);
        foreach ($permissions as $code) {
            DB::table('role_permissions')->insert([
                'role_id' => $role->id,
                'permission_id' => Permission::query()->where('code', $code)->value('id'),
                'created_at' => now(),
            ]);
        }
        DB::table('admin_roles')->insert(['admin_id' => $admin->id, 'role_id' => $role->id, 'created_at' => now()]);

        return $admin;
    }

    /** @return array<string, mixed> */
    private function sliderPayload(array $override = []): array
    {
        return array_merge(['title' => 'Khai trương', 'subtitle' => 'Giảm 10%', 'link_url' => '/san-pham', 'is_active' => '1', 'sort_order' => 1], $override);
    }

    public function test_rbac_guards_every_content_route(): void
    {
        $viewer = $this->adminWith(['slider.view'], 'viewer@taphoa.local');
        $none = $this->adminWith(['product.view'], 'none@taphoa.local');
        $baseline = Slider::query()->count(); // StorefrontSeeder ships default sliders
        $slider = Slider::query()->create(['title' => 'S', 'sort_order' => 0, 'is_active' => true]);

        foreach (['admin.sliders.index', 'admin.banners.index', 'admin.featured.index'] as $name) {
            $this->actingAs($viewer, 'admin')->get(route($name))->assertOk();
            $this->actingAs($none, 'admin')->get(route($name))->assertForbidden();
        }

        $this->actingAs($viewer, 'admin')->get(route('admin.sliders.create'))->assertForbidden();
        $this->actingAs($viewer, 'admin')->post(route('admin.sliders.store'), $this->sliderPayload())->assertForbidden();
        $this->actingAs($viewer, 'admin')->put(route('admin.sliders.update', $slider->id), $this->sliderPayload())->assertForbidden();
        $this->actingAs($viewer, 'admin')->delete(route('admin.sliders.destroy', $slider->id))->assertForbidden();
        $this->actingAs($viewer, 'admin')->post(route('admin.banners.store'), $this->sliderPayload(['position' => 'HOME_TILE']))->assertForbidden();
        $this->actingAs($viewer, 'admin')->put(route('admin.featured.categories'), [])->assertForbidden();
        $this->actingAs($viewer, 'admin')->put(route('admin.featured.products'), ['shown' => [1]])->assertForbidden();

        $this->assertSame($baseline + 1, Slider::query()->count());
    }

    public function test_slider_crud_converts_display_time_to_utc_and_audits(): void
    {
        Storage::fake('public');
        $admin = $this->superAdmin();
        $baseline = Slider::query()->count();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.sliders.store'), $this->sliderPayload([
                'starts_at' => '2026-12-20T08:00',
                'ends_at' => '2026-12-25T20:30',
                'image' => UploadedFile::fake()->image('hero.jpg', 800, 300),
            ]))
            ->assertRedirect(route('admin.sliders.index'));

        $slider = Slider::query()->where('title', 'Khai trương')->sole();
        $this->assertSame('2026-12-20 01:00:00', $slider->starts_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-25 13:30:00', $slider->ends_at?->format('Y-m-d H:i:s'));
        Storage::disk('public')->assertExists((string) $slider->image_path);
        $oldImage = (string) $slider->image_path;

        $this->actingAs($admin, 'admin')
            ->put(route('admin.sliders.update', $slider->id), $this->sliderPayload([
                'title' => 'Đổi tiêu đề', 'is_active' => '0',
                'image' => UploadedFile::fake()->image('new.png', 800, 300),
            ]))
            ->assertRedirect(route('admin.sliders.index'));

        $slider->refresh();
        $this->assertSame('Đổi tiêu đề', $slider->title);
        $this->assertFalse($slider->is_active);
        $this->assertNull($slider->starts_at);
        Storage::disk('public')->assertMissing($oldImage);
        Storage::disk('public')->assertExists((string) $slider->image_path);

        $this->actingAs($admin, 'admin')->get(route('admin.sliders.index'))->assertOk()->assertSee('Đổi tiêu đề');
        $this->actingAs($admin, 'admin')->delete(route('admin.sliders.destroy', $slider->id))->assertRedirect();
        $this->assertSame($baseline, Slider::query()->count());
        Storage::disk('public')->assertMissing((string) $slider->image_path);

        $actions = DB::table('audit_logs')->where('module', 'Slider')->pluck('action')->all();
        $this->assertEqualsCanonicalizing(['slider.created', 'slider.updated', 'slider.deleted'], $actions);
    }

    public function test_validation_rejects_bad_uploads_unsafe_urls_and_inverted_dates(): void
    {
        Storage::fake('public');
        $admin = $this->superAdmin();
        $baseline = Slider::query()->count();

        $this->actingAs($admin, 'admin')->post(route('admin.sliders.store'), $this->sliderPayload([
            'image' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php'),
        ]))->assertSessionHasErrors('image');

        $this->actingAs($admin, 'admin')->post(route('admin.sliders.store'), $this->sliderPayload([
            'image' => UploadedFile::fake()->image('big.jpg')->size(4000),
        ]))->assertSessionHasErrors('image');

        foreach (['javascript:alert(1)', 'data:text/html,x', '//evil.example', 'ftp://x.example', 'san pham'] as $bad) {
            $this->actingAs($admin, 'admin')->post(route('admin.sliders.store'), $this->sliderPayload(['link_url' => $bad]))
                ->assertSessionHasErrors('link_url');
        }
        foreach (['/san-pham?sort=newest', 'https://example.com/a'] as $good) {
            $this->actingAs($admin, 'admin')->post(route('admin.sliders.store'), $this->sliderPayload(['link_url' => $good]))
                ->assertSessionDoesntHaveErrors();
        }

        $this->actingAs($admin, 'admin')->post(route('admin.sliders.store'), $this->sliderPayload([
            'starts_at' => '2026-12-25T10:00', 'ends_at' => '2026-12-20T10:00',
        ]))->assertSessionHasErrors('ends_at');

        $this->actingAs($admin, 'admin')->post(route('admin.banners.store'), $this->sliderPayload(['position' => 'SIDEBAR']))
            ->assertSessionHasErrors('position');

        $this->assertSame($baseline + 2, Slider::query()->count());
    }

    public function test_banner_crud(): void
    {
        Storage::fake('public');
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')->post(route('admin.banners.store'), $this->sliderPayload([
            'position' => 'HOME_WIDE', 'image' => UploadedFile::fake()->image('b.webp', 1200, 300),
        ]))->assertRedirect(route('admin.banners.index'));

        $banner = Banner::query()->sole();
        $this->assertSame('HOME_WIDE', $banner->position);
        Storage::disk('public')->assertExists((string) $banner->image_path);

        $this->actingAs($admin, 'admin')->put(route('admin.banners.update', $banner->id), $this->sliderPayload(['position' => 'HOME_TILE', 'title' => 'Mới']))
            ->assertRedirect();
        $this->assertSame('HOME_TILE', $banner->refresh()->position);
        $this->assertNotNull($banner->image_path, 'image is kept when none is uploaded');

        $this->actingAs($admin, 'admin')->get(route('admin.banners.index'))->assertOk()->assertSee('Mới');
        $this->actingAs($admin, 'admin')->delete(route('admin.banners.destroy', $banner->id))->assertRedirect();
        $this->assertSame(0, Banner::query()->count());
        $this->actingAs($admin, 'admin')->get(route('admin.banners.edit', 999))->assertNotFound();
    }

    public function test_storefront_shows_only_active_in_period_content_in_order(): void
    {
        $now = now();
        $make = fn (string $class, array $a) => $class::query()->create($a + ['sort_order' => 0, 'is_active' => true]);

        $make(Slider::class, ['title' => 'SLD-OK-2', 'sort_order' => 2]);
        $make(Slider::class, ['title' => 'SLD-OK-1', 'sort_order' => 1, 'starts_at' => $now->copy()->subDay(), 'ends_at' => $now->copy()->addDay()]);
        $make(Slider::class, ['title' => 'SLD-OFF', 'is_active' => false]);
        $make(Slider::class, ['title' => 'SLD-FUTURE', 'starts_at' => $now->copy()->addDay()]);
        $make(Slider::class, ['title' => 'SLD-EXPIRED', 'ends_at' => $now->copy()->subMinute()]);

        $make(Banner::class, ['position' => 'HOME_TILE', 'title' => 'BNR-TILE']);
        $make(Banner::class, ['position' => 'HOME_WIDE', 'title' => 'BNR-WIDE']);
        $make(Banner::class, ['position' => 'HOME_TILE', 'title' => 'BNR-TILE-OFF', 'is_active' => false]);
        $make(Banner::class, ['position' => 'HOME_TILE', 'title' => 'BNR-TILE-EXPIRED', 'ends_at' => $now->copy()->subHour()]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('SLD-OK-1', $html);
        $this->assertStringContainsString('SLD-OK-2', $html);
        $this->assertLessThan(strpos($html, 'SLD-OK-2'), strpos($html, 'SLD-OK-1'));
        foreach (['SLD-OFF', 'SLD-FUTURE', 'SLD-EXPIRED', 'BNR-TILE-OFF', 'BNR-TILE-EXPIRED'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }
        $this->assertStringContainsString('BNR-TILE', $html);
        $this->assertStringContainsString('BNR-WIDE', $html);
    }

    public function test_featured_categories_and_products_are_managed_and_ordered_on_the_storefront(): void
    {
        $admin = $this->superAdmin();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);

        $catA = $categories->create(['name' => 'Cat Alpha', 'description' => 'giữ nguyên mô tả'], $admin->id, $admin->name);
        $catB = $categories->create(['name' => 'Cat Beta'], $admin->id, $admin->name);
        $p1 = $products->createProduct(['name' => 'Sản phẩm Một', 'category_id' => $catA->id, 'status' => 'ACTIVE'], $admin->id, $admin->name);
        $p2 = $products->createProduct(['name' => 'Sản phẩm Hai', 'category_id' => $catA->id, 'status' => 'ACTIVE'], $admin->id, $admin->name);

        $this->actingAs($admin, 'admin')->get(route('admin.featured.index'))->assertOk()->assertSee('Cat Alpha')->assertSee('Sản phẩm Một');

        $this->actingAs($admin, 'admin')->put(route('admin.featured.categories'), [
            'featured' => [$catB->id, $catA->id],
            'order' => [$catA->id => 2, $catB->id => 1],
        ])->assertRedirect();

        $this->assertTrue($categories->find($catA->id)->isFeatured);
        $this->assertSame(2, $categories->find($catA->id)->featuredSortOrder);
        $this->assertSame('giữ nguyên mô tả', $categories->find($catA->id)->description, 'narrow update leaves other fields alone');
        $this->assertSame(['Cat Beta', 'Cat Alpha'], array_map(fn ($c) => $c->name, array_values(array_filter(
            $categories->listFeatured(), fn ($c) => in_array($c->id, [$catA->id, $catB->id], true),
        ))));

        $this->actingAs($admin, 'admin')->put(route('admin.featured.products'), [
            'shown' => [$p1->id, $p2->id],
            'featured' => [$p2->id],
            'order' => [$p2->id => 5],
        ])->assertRedirect();

        $this->assertFalse($products->find($p1->id)->isFeatured);
        $this->assertTrue($products->find($p2->id)->isFeatured);
        $this->assertSame(5, $products->find($p2->id)->featuredSortOrder);
        $this->assertSame('Sản phẩm Một', $products->find($p1->id)->name);

        // Un-featuring only touches products that were on the submitted page.
        $this->actingAs($admin, 'admin')->put(route('admin.featured.products'), ['shown' => [$p1->id]])->assertRedirect();
        $this->assertTrue($products->find($p2->id)->isFeatured);

        $this->assertSame(2, DB::table('audit_logs')->where('action', 'category.featured_changed')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'product.featured_changed')->count());

        $this->get('/')->assertOk()->assertSee('Cat Beta');
    }
}
