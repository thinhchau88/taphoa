<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Inventory\Models\GoodsReceipt;
use App\Modules\Inventory\Models\GoodsReceiptImage;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Enums\ProductStatus;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Qa\Support\Reconciler;
use Tests\TestCase;

class GoodsReceiptEnhancementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_multi_item_and_multi_photo_goods_receipt_creation_detail_view_and_reconciler_invariants(): void
    {
        $mediaDisk = (string) config('filesystems.media_disk', 'public');
        Storage::fake($mediaDisk);

        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var SupplierDirectory $suppliers */
        $suppliers = app(SupplierDirectory::class);

        $unitId = (int) DB::table('units')->value('id');
        $category = $categories->create(['name' => 'Đồ uống nhập kho'], $admin->id, $admin->name);
        $supplier = $suppliers->create([
            'name' => 'Nhà phân phối Miền Nam',
            'phone' => '0909123456',
            'is_active' => true,
        ], $admin->id, $admin->name);

        $p1 = $products->createProduct([
            'category_id' => $category->id,
            'name' => 'Bia Tiger Lon 330ml',
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'TIGER-330',
            'unit_id' => $unitId,
        ], $admin->id, $admin->name);

        $p2 = $products->createProduct([
            'category_id' => $category->id,
            'name' => 'Nước suối Lavie 500ml',
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'LAVIE-500',
            'unit_id' => $unitId,
        ], $admin->id, $admin->name);

        $unit1Id = $p1->defaultVariant()?->basisUnit()?->id;
        $unit2Id = $p2->defaultVariant()?->basisUnit()?->id;
        $this->assertNotNull($unit1Id);
        $this->assertNotNull($unit2Id);

        $photo1 = UploadedFile::fake()->image('phieu-giao-hang.jpg', 800, 600);
        $photo2 = UploadedFile::fake()->image('anh-hang-thuc-te.png', 800, 600);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.goods-receipts.store'), [
                'supplier_id' => $supplier->id,
                'supplier_invoice_no' => 'HD-MN-2026-099',
                'note' => 'Giao đủ hàng, nguyên đai nguyên kiện',
                'items' => [
                    [
                        'variant_unit_id' => $unit1Id,
                        'quantity' => 5,
                        'unit_cost' => 120000,
                        'batch_code' => 'LOT-TIGER-01',
                        'manufactured_on' => '2026-06-01',
                        'expires_on' => '2027-06-01',
                    ],
                    [
                        'variant_unit_id' => $unit2Id,
                        'quantity' => 10,
                        'unit_cost' => 25000,
                        'batch_code' => 'LOT-LAVIE-02',
                        'manufactured_on' => '2026-07-01',
                        'expires_on' => '2027-07-01',
                    ],
                ],
                'images' => [$photo1, $photo2],
            ])
            ->assertRedirect(route('admin.goods-receipts.index'))
            ->assertSessionHas('success');

        /** @var GoodsReceipt $receipt */
        $receipt = GoodsReceipt::query()->with(['items', 'images'])->latest('id')->firstOrFail();
        $this->assertSame('850000.00', $receipt->total_amount);
        $this->assertCount(2, $receipt->items);
        $this->assertCount(2, $receipt->images);

        foreach ($receipt->images as $img) {
            $this->assertStringStartsWith('goods-receipts/'.$receipt->code.'/', $img->path);
            Storage::disk($mediaDisk)->assertExists($img->path);
            $this->assertSame($admin->id, $img->uploaded_by_admin_id);
        }

        // Index page shows staff name, item count, photo count, and detail link
        $this->actingAs($admin, 'admin')
            ->get(route('admin.goods-receipts.index'))
            ->assertOk()
            ->assertSee($receipt->code)
            ->assertSee($admin->name)
            ->assertSee('2 dòng')
            ->assertSee(route('admin.goods-receipts.show', $receipt->id));

        // Detail page displays full header, staff, datetime, items, costs, and confirmation photos
        $this->actingAs($admin, 'admin')
            ->get(route('admin.goods-receipts.show', $receipt->id))
            ->assertOk()
            ->assertSee($receipt->code)
            ->assertSee('Nhà phân phối Miền Nam')
            ->assertSee('HD-MN-2026-099')
            ->assertSee('Giao đủ hàng, nguyên đai nguyên kiện')
            ->assertSee($admin->name)
            ->assertSee('Bia Tiger Lon 330ml')
            ->assertSee('TIGER-330')
            ->assertSee('LOT-TIGER-01')
            ->assertSee('Nước suối Lavie 500ml')
            ->assertSee('LAVIE-500')
            ->assertSee('LOT-LAVIE-02')
            ->assertSee('phieu-giao-hang.jpg')
            ->assertSee('anh-hang-thuc-te.png')
            ->assertSee('850.000');

        // All 32 financial & inventory SQL invariants must remain 100% clean
        $this->assertSame([], Reconciler::violations());
    }

    public function test_appending_confirmation_photos_on_posted_receipt_respects_permissions_and_keeps_accounting_immutable(): void
    {
        $mediaDisk = (string) config('filesystems.media_disk', 'public');
        Storage::fake($mediaDisk);

        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);

        $unitId = (int) DB::table('units')->value('id');
        $category = $categories->create(['name' => 'Thực phẩm khô'], $admin->id, $admin->name);
        $product = $products->createProduct([
            'category_id' => $category->id,
            'name' => 'Gạo ST25 5kg',
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'GAO-ST25-5KG',
            'unit_id' => $unitId,
        ], $admin->id, $admin->name);
        $variantUnitId = $product->defaultVariant()?->basisUnit()?->id;
        $this->assertNotNull($variantUnitId);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.goods-receipts.store'), [
                'items' => [[
                    'variant_unit_id' => $variantUnitId,
                    'quantity' => 4,
                    'unit_cost' => 150000,
                ]],
            ])
            ->assertRedirect(route('admin.goods-receipts.index'));

        /** @var GoodsReceipt $receipt */
        $receipt = GoodsReceipt::query()->latest('id')->firstOrFail();

        $beforeTotal = $receipt->total_amount;
        $beforeTxCount = DB::table('inventory_transactions')->count();
        $beforeStockQty = (int) DB::table('inventory_stocks')
            ->where('product_variant_unit_id', $variantUnitId)
            ->value('on_hand_quantity');

        // Cashier without inventory.receipt.create is forbidden (403)
        $cashier = Admin::query()->create([
            'name' => 'Thu ngân ca sáng',
            'email' => 'cashier-receipt-test@taphoa.local',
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
            ->post(route('admin.goods-receipts.images.store', $receipt->id), [
                'images' => [UploadedFile::fake()->image('unauthorized.jpg', 400, 400)],
            ])
            ->assertForbidden();

        // Invalid non-image file is rejected
        $this->actingAs($admin, 'admin')
            ->post(route('admin.goods-receipts.images.store', $receipt->id), [
                'images' => [UploadedFile::fake()->create('invoice.pdf', 100, 'application/pdf')],
            ])
            ->assertSessionHasErrors(['images.0']);

        // Authorized staff appends 2 confirmation photos on POSTED receipt
        $this->actingAs($admin, 'admin')
            ->post(route('admin.goods-receipts.images.store', $receipt->id), [
                'images' => [
                    UploadedFile::fake()->image('bo-sung-1.jpg', 600, 400),
                    UploadedFile::fake()->image('bo-sung-2.webp', 600, 400),
                ],
                'caption' => 'Biên bản bàn giao ký bổ sung',
            ])
            ->assertRedirect(route('admin.goods-receipts.show', $receipt->id))
            ->assertSessionHas('success');

        $images = GoodsReceiptImage::query()->where('goods_receipt_id', $receipt->id)->orderBy('sort_order')->get();
        $this->assertCount(2, $images);
        $this->assertSame('Biên bản bàn giao ký bổ sung', $images[0]->caption);
        $this->assertSame(1, $images[0]->sort_order);
        $this->assertSame(2, $images[1]->sort_order);
        Storage::disk($mediaDisk)->assertExists($images[0]->path);
        Storage::disk($mediaDisk)->assertExists($images[1]->path);

        // Audit log recorded and accounting/stock records remain 100% untouched
        $this->assertTrue(
            DB::table('audit_logs')
                ->where('action', 'goods_receipt.images_attached')
                ->where('auditable_id', $receipt->id)
                ->exists()
        );
        $receipt->refresh();
        $this->assertSame($beforeTotal, $receipt->total_amount);
        $this->assertSame($beforeTxCount, DB::table('inventory_transactions')->count());
        $this->assertSame(
            $beforeStockQty,
            (int) DB::table('inventory_stocks')->where('product_variant_unit_id', $variantUnitId)->value('on_hand_quantity')
        );
        $this->assertSame([], Reconciler::violations());
    }

    public function test_stock_adjustments_purchase_order_create_and_goods_receipt_create_handle_soft_deleted_variants_safely(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);

        $unitId = (int) DB::table('units')->value('id');
        $category = $categories->create(['name' => 'Danh mục test xóa mềm'], $admin->id, $admin->name);
        $product = $products->createProduct([
            'category_id' => $category->id,
            'name' => 'Sản phẩm sẽ bị xóa mềm',
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'SOFT-DEL-01',
            'unit_id' => $unitId,
        ], $admin->id, $admin->name);

        $variantId = $product->defaultVariant()?->id;
        $variantUnitId = $product->defaultVariant()?->basisUnit()?->id;
        $this->assertNotNull($variantId);
        $this->assertNotNull($variantUnitId);

        // Soft-delete the variant while its ProductVariantUnit row stays is_active = 1
        DB::table('product_variants')->where('id', $variantId)->update(['deleted_at' => now()]);

        $this->assertNull($products->findSellableUnit($variantUnitId));

        $this->actingAs($admin, 'admin')
            ->get(route('admin.stock-adjustments.index'))
            ->assertOk();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.purchase-orders.create'))
            ->assertOk();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.goods-receipts.create'))
            ->assertOk();
    }
}
