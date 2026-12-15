<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Category\Models\Category;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminCategoryTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_admin_categories_index_renders_200_with_existing_categories_regression(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);

        $created = $categories->create([
            'name' => 'Đồ uống giải khát',
            'slug' => 'do-uong-giai-khat',
            'sort_order' => 15,
            'is_active' => true,
            'is_featured' => true,
            'featured_sort_order' => 2,
        ], $admin->id, $admin->name);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Đồ uống giải khát')
            ->assertSee('do-uong-giai-khat')
            ->assertSee('15')
            ->assertSee(route('categories.show', $created->slug));
    }

    public function test_admin_can_upload_replace_and_remove_thumbnail_banner_and_description_with_reference_safe_cleanup(): void
    {
        $mediaDisk = (string) config('filesystems.media_disk', 'public');
        Storage::fake($mediaDisk);

        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);

        // 1. Create with thumbnail, banner, and description
        $thumb1 = UploadedFile::fake()->image('thumb-1.png', 400, 400);
        $banner1 = UploadedFile::fake()->image('banner-1.jpg', 1200, 300);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.categories.store'), [
                'name' => 'Bánh kẹo nhập khẩu',
                'slug' => 'banh-keo-nhap-khau',
                'description' => 'Các loại bánh quy, kẹo dẻo và socola chính hãng.',
                'image' => $thumb1,
                'banner' => $banner1,
                'sort_order' => 3,
                'is_active' => '1',
                'is_featured' => '1',
            ])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success');

        $cat = $categories->findBySlug('banh-keo-nhap-khau');
        $this->assertNotNull($cat);
        $this->assertSame('Các loại bánh quy, kẹo dẻo và socola chính hãng.', $cat->description);
        $this->assertNotNull($cat->imagePath);
        $this->assertNotNull($cat->bannerPath);
        Storage::disk($mediaDisk)->assertExists($cat->imagePath);
        Storage::disk($mediaDisk)->assertExists($cat->bannerPath);

        $oldThumbPath = $cat->imagePath;
        $oldBannerPath = $cat->bannerPath;

        // 2. Replace thumbnail & banner → old unreferenced files must be cleaned up
        $thumb2 = UploadedFile::fake()->image('thumb-2.webp', 400, 400);
        $banner2 = UploadedFile::fake()->image('banner-2.png', 1200, 300);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.categories.update', $cat->id), [
                'name' => 'Bánh kẹo nhập khẩu',
                'slug' => 'banh-keo-nhap-khau',
                'description' => 'Mô tả đã cập nhật.',
                'image' => $thumb2,
                'banner' => $banner2,
                'sort_order' => 3,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.categories.index'));

        $updated = $categories->find($cat->id);
        $this->assertNotNull($updated);
        $this->assertSame('Mô tả đã cập nhật.', $updated->description);
        $this->assertNotNull($updated->imagePath);
        $this->assertNotNull($updated->bannerPath);
        $this->assertNotSame($oldThumbPath, $updated->imagePath);
        $this->assertNotSame($oldBannerPath, $updated->bannerPath);
        Storage::disk($mediaDisk)->assertMissing($oldThumbPath);
        Storage::disk($mediaDisk)->assertMissing($oldBannerPath);
        Storage::disk($mediaDisk)->assertExists($updated->imagePath);
        Storage::disk($mediaDisk)->assertExists($updated->bannerPath);

        // 3. Reference-safe cleanup: if another category shares the same thumbnail path, removing it here must NOT delete the file
        $sharedThumbPath = $updated->imagePath;
        $secondCat = $categories->create([
            'name' => 'Danh mục dùng chung ảnh',
            'slug' => 'danh-muc-dung-chung-anh',
            'image_path' => $sharedThumbPath,
            'is_active' => true,
        ], $admin->id, $admin->name);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.categories.update', $cat->id), [
                'name' => 'Bánh kẹo nhập khẩu',
                'slug' => 'banh-keo-nhap-khau',
                'remove_image' => '1',
                'remove_banner' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.categories.index'));

        $cleared = $categories->find($cat->id);
        $this->assertNotNull($cleared);
        $this->assertNull($cleared->imagePath);
        $this->assertNull($cleared->bannerPath);
        // Banner was unreferenced → deleted; Thumbnail still referenced by $secondCat → preserved
        Storage::disk($mediaDisk)->assertMissing($updated->bannerPath);
        Storage::disk($mediaDisk)->assertExists($sharedThumbPath);

        // Now clear from the second category → file is finally unreferenced and deleted
        $this->actingAs($admin, 'admin')
            ->put(route('admin.categories.update', $secondCat->id), [
                'name' => $secondCat->name,
                'slug' => $secondCat->slug,
                'remove_image' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.categories.index'));

        $this->assertNull(Category::query()->find($secondCat->id)?->image_path);
        Storage::disk($mediaDisk)->assertMissing($sharedThumbPath);
    }

    public function test_admin_category_rejects_invalid_media_file_types(): void
    {
        $mediaDisk = (string) config('filesystems.media_disk', 'public');
        Storage::fake($mediaDisk);

        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $fakePdf = UploadedFile::fake()->create('not-an-image.pdf', 100, 'application/pdf');

        $this->actingAs($admin, 'admin')
            ->post(route('admin.categories.store'), [
                'name' => 'Danh mục lỗi ảnh',
                'image' => $fakePdf,
                'banner' => $fakePdf,
            ])
            ->assertSessionHasErrors(['image', 'banner']);
    }
}
