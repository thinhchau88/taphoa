<?php

declare(strict_types=1);

namespace Tests\Feature\Product;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Product\Contracts\AttributeCatalog;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Shared\Exceptions\BusinessException;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CategoryAttributeScopingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_category_scoped_attributes_inherit_from_parent_restrict_variant_generation_and_scope_storefront_filters(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var AttributeCatalog $attributes */
        $attributes = app(AttributeCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);

        $weight = $attributes->createAttribute([
            'code' => 'CAT_SCOPE_WEIGHT',
            'name' => 'Khối lượng bột giặt',
            'is_variant_defining' => true,
            'is_filterable' => true,
        ], $admin->id, $admin->name);
        $w800 = $attributes->addValue($weight->id, '800g');
        $w36 = $attributes->addValue($weight->id, '3.6kg');

        $flavor = $attributes->createAttribute([
            'code' => 'CAT_SCOPE_FLAVOR',
            'name' => 'Hương vị đồ ăn',
            'is_variant_defining' => true,
            'is_filterable' => true,
        ], $admin->id, $admin->name);
        $fBeef = $attributes->addValue($flavor->id, 'Bò hầm');

        $volume = $attributes->createAttribute([
            'code' => 'CAT_SCOPE_VOLUME',
            'name' => 'Thể tích nước',
            'is_variant_defining' => true,
            'is_filterable' => true,
        ], $admin->id, $admin->name);
        $attributes->addValue($volume->id, '330ml');

        $parentCat = $categories->create(['name' => 'Giặt xả & Vệ sinh'], $admin->id, $admin->name);
        $childCat = $categories->create(['name' => 'Bột giặt', 'parent_id' => $parentCat->id], $admin->id, $admin->name);
        $unconfiguredCat = $categories->create(['name' => 'Danh mục chưa cấu hình'], $admin->id, $admin->name);

        // Assign ONLY Khối lượng to parent category Giặt xả via Admin HTTP
        $this->actingAs($admin, 'admin')
            ->put(route('admin.categories.update', $parentCat->id), [
                'name' => $parentCat->name,
                'slug' => $parentCat->slug,
                'is_active' => '1',
                'sync_attributes' => '1',
                'attribute_ids' => [$weight->id],
            ])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success');

        $this->assertTrue(DB::table('audit_logs')->where('action', 'category_attributes.synced')->exists());

        // Child category Bột giặt has no direct attributes, so it inherits Khối lượng from parent Giặt xả
        $this->assertSame([], $attributes->listDirectAttributeIdsForCategory($childCat->id));
        $effectiveForChild = $attributes->listForCategory($childCat->id, fallbackToAll: false);
        $this->assertCount(1, $effectiveForChild);
        $this->assertSame($weight->id, $effectiveForChild[0]->id);

        // Child category edit screen displays inheritance notice
        $this->actingAs($admin, 'admin')
            ->get(route('admin.categories.edit', $childCat->id))
            ->assertOk()
            ->assertSee('Đang kế thừa từ danh mục cha')
            ->assertSee('Khối lượng bột giặt');

        // Product inside Bột giặt only displays Khối lượng in variant generator (hides Hương vị & Thể tích)
        $detergent = $products->createProduct([
            'name' => 'Bột giặt OMO Matic',
            'category_id' => $childCat->id,
            'product_type' => 'VARIABLE',
            'sku' => 'OMO-MATIC',
            'status' => 'ACTIVE',
        ], $admin->id, $admin->name);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.products.edit', $detergent->id))
            ->assertOk()
            ->assertSee('Khối lượng bột giặt')
            ->assertSee('800g')
            ->assertSee('3.6kg')
            ->assertDontSee('Hương vị đồ ăn')
            ->assertDontSee('Thể tích nước');

        // Generating variants with allowed attribute (Khối lượng) succeeds
        $created = $products->generateVariants(
            productId: $detergent->id,
            attributeValueIdsByAttribute: [$weight->id => [$w800->id, $w36->id]],
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );
        $this->assertCount(2, $created);

        // Generating variants with disallowed attribute (Hương vị) is rejected at backend
        try {
            $products->generateVariants(
                productId: $detergent->id,
                attributeValueIdsByAttribute: [$flavor->id => [$fBeef->id]],
                actorAdminId: $admin->id,
                actorName: $admin->name,
            );
            $this->fail('Expected BusinessException for disallowed category attribute.');
        } catch (BusinessException $e) {
            $this->assertSame('variant.attribute_not_allowed_for_category', $e->errorCode());
        }

        // Storefront catalog filtered by Bột giặt only renders Khối lượng in sidebar filter
        $this->get(route('products.index', ['category_id' => $childCat->id]))
            ->assertOk()
            ->assertSee('Khối lượng bột giặt')
            ->assertDontSee('Hương vị đồ ăn')
            ->assertDontSee('Thể tích nước');

        // Unconfigured category falls back to all attributes (backward compatibility)
        $fallbackAttrs = $attributes->listForCategory($unconfiguredCat->id, fallbackToAll: true);
        $fallbackIds = array_map(static fn ($a): int => $a->id, $fallbackAttrs);
        $this->assertContains($weight->id, $fallbackIds);
        $this->assertContains($flavor->id, $fallbackIds);
        $this->assertContains($volume->id, $fallbackIds);
    }
}
