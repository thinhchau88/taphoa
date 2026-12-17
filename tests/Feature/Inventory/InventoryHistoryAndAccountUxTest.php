<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Inventory\Contracts\StockConversionPort;
use App\Modules\Inventory\Models\InventoryBatch;
use App\Modules\Inventory\Models\InventoryTransaction;
use App\Modules\Order\Enums\OrderPaymentStatus;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Order\Models\Order;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Enums\ProductStatus;
use App\Shared\Support\BusinessTime;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InventoryHistoryAndAccountUxTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_inventory_transactions_filter_by_product_sku_date_and_render_permission_aware_links(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        /** @var StockConversionPort $conversions */
        $conversions = app(StockConversionPort::class);
        /** @var BusinessTime $time */
        $time = app(BusinessTime::class);

        $lonUnitId = (int) (DB::table('units')->where('code', 'LON')->value('id') ?? DB::table('units')->value('id'));
        $thungUnitId = (int) (DB::table('units')->where('code', 'THUNG24')->value('id') ?? DB::table('units')->orderByDesc('id')->value('id'));

        $cat = $categories->create(['name' => 'UX Inventory History Cat'], $admin->id, $admin->name);
        $p1 = $products->createProduct([
            'category_id' => $cat->id,
            'name' => 'Trà Đào Cam Sả UX',
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'UX-TRADAOCAM',
            'unit_id' => $lonUnitId,
        ], $admin->id, $admin->name);

        $p1VariantId = $p1->defaultVariant()?->id;
        $p1BasisUnitId = $p1->defaultVariant()?->basisUnit()?->id;
        $this->assertNotNull($p1VariantId);
        $this->assertNotNull($p1BasisUnitId);

        $p1CartonUnit = $products->addVariantUnit($p1VariantId, [
            'unit_id' => $thungUnitId,
            'conversion_factor' => 24,
            'is_sellable_online' => true,
            'is_sellable_pos' => true,
            'is_purchasable' => true,
            'is_active' => true,
        ], $admin->id, $admin->name);

        $p2 = $products->createProduct([
            'category_id' => $cat->id,
            'name' => 'Cà Phê Đen Đá UX',
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'UX-CAPHEDEN',
            'unit_id' => $lonUnitId,
        ], $admin->id, $admin->name);
        $p2UnitId = $p2->defaultVariant()?->basisUnit()?->id;
        $this->assertNotNull($p2UnitId);

        $gr1 = $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $p1CartonUnit->id,
                'quantity' => 2,
                'unit_cost' => 240000,
                'batch_code' => 'LOT-UX-TD-01',
            ]],
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $p2UnitId,
                'quantity' => 10,
                'unit_cost' => 15000,
                'batch_code' => 'LOT-UX-CF-01',
            ]],
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        $batch = InventoryBatch::query()->where('batch_code', 'LOT-UX-TD-01')->firstOrFail();
        $conv = $conversions->convert(
            lines: [[
                'batch_id' => $batch->id,
                'source_variant_unit_id' => $p1CartonUnit->id,
                'target_variant_unit_id' => $p1BasisUnitId,
                'source_quantity' => 1,
            ]],
            reason: 'Tách lẻ test lịch sử kho',
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        // Create a synthetic ORDER transaction row referencing a real order to verify permission-aware ORDER link
        $txRow = InventoryTransaction::query()->where('source_type', 'GOODS_RECEIPT')->where('source_id', $gr1->id)->firstOrFail();
        $orderTx = $txRow->replicate();
        $orderTx->source_type = 'ORDER';
        $orderTx->source_id = 9991;
        $orderTx->reason = 'Xuất bán đơn hàng test';
        $orderTx->save();

        $today = $time->businessDate();

        // 1. Search by Vietnamese/folded product name returns only Trà Đào
        $this->actingAs($admin, 'admin')
            ->get(route('admin.inventory.transactions', ['q' => 'Tra Dao']))
            ->assertOk()
            ->assertSee('Trà Đào Cam Sả UX')
            ->assertDontSee('Cà Phê Đen Đá UX')
            ->assertSee(route('admin.goods-receipts.show', $gr1->id))
            ->assertSee(route('admin.stock-conversions.show', $conv->id))
            ->assertSee(route('admin.orders.show', 9991));

        // 2. Search by SKU
        $this->actingAs($admin, 'admin')
            ->get(route('admin.inventory.transactions', ['q' => 'UX-CAPHEDEN']))
            ->assertOk()
            ->assertSee('Cà Phê Đen Đá UX')
            ->assertDontSee('Trà Đào Cam Sả UX');

        // 3. Date range filter (matching today vs out-of-range past date)
        $this->actingAs($admin, 'admin')
            ->get(route('admin.inventory.transactions', ['date_from' => $today, 'date_to' => $today]))
            ->assertOk()
            ->assertSee('Trà Đào Cam Sả UX')
            ->assertSee('Cà Phê Đen Đá UX');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.inventory.transactions', ['date_from' => '2020-01-01', 'date_to' => '2020-01-02']))
            ->assertOk()
            ->assertSee('Không tìm thấy giao dịch kho phù hợp.')
            ->assertDontSee('Trà Đào Cam Sả UX');

        // 4. Permission-aware link check: admin with ONLY inventory.view sees GOODS_RECEIPT link but NOT ORDER or STOCK_CONVERSION links
        $invViewerRoleId = DB::table('roles')->insertGetId([
            'code' => 'INV_VIEW_ONLY_UX',
            'name' => 'Xem kho chỉ đọc',
            'description' => 'Test role',
            'is_system' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $invViewPermId = (int) DB::table('permissions')->where('code', 'inventory.view')->value('id');
        DB::table('role_permissions')->insert([
            'role_id' => $invViewerRoleId,
            'permission_id' => $invViewPermId,
            'created_at' => now(),
        ]);

        $invViewer = Admin::query()->create([
            'name' => 'Nhân viên xem kho',
            'email' => 'inv-viewer-ux@taphoa.local',
            'password' => Hash::make('secret123'),
            'status' => 'ACTIVE',
        ]);
        DB::table('admin_roles')->insert([
            'admin_id' => $invViewer->id,
            'role_id' => $invViewerRoleId,
            'created_at' => now(),
        ]);

        $this->actingAs($invViewer, 'admin')
            ->get(route('admin.inventory.transactions', ['q' => 'Tra Dao']))
            ->assertOk()
            ->assertSee(route('admin.goods-receipts.show', $gr1->id))
            ->assertDontSee(route('admin.orders.show', 9991))
            ->assertDontSee(route('admin.stock-conversions.show', $conv->id))
            ->assertSee('ORDER #9991');
    }

    public function test_customer_account_pages_render_sticky_sidebar_and_color_coded_order_status_badges(): void
    {
        $retailGroupId = (int) CustomerGroup::query()->where('code', 'RETAIL')->value('id');
        $customer = Customer::query()->create([
            'code' => 'KH-UX-001',
            'name' => 'Nguyễn Văn UX',
            'search_name' => 'nguyen van ux',
            'phone' => '0911222333',
            'email' => 'ux-customer@example.com',
            'password' => Hash::make('Secret12345'),
            'customer_group_id' => $retailGroupId,
            'status' => 'ACTIVE',
        ]);

        $completedOrder = Order::query()->create([
            'code' => 'ON-UX-COMPLETED',
            'channel' => 'ONLINE',
            'fulfilment_type' => 'DELIVERY',
            'customer_id' => $customer->id,
            'is_walk_in' => false,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'customer_group_id' => $retailGroupId,
            'customer_group_code' => 'RETAIL',
            'customer_group_name' => 'Khách lẻ',
            'price_list_code' => 'RETAIL',
            'price_list_name' => 'Giá bán lẻ',
            'payment_method_code' => 'COD',
            'status' => OrderStatus::COMPLETED,
            'payment_status' => OrderPaymentStatus::PAID,
            'inventory_status' => 'ISSUED',
            'debt_status' => 'NONE',
            'items_subtotal' => '100000.00',
            'items_discount_total' => '0.00',
            'order_discount_amount' => '0.00',
            'shipping_fee' => '0.00',
            'grand_total' => '100000.00',
            'paid_amount' => '100000.00',
            'ordered_at' => now(),
        ]);

        $cancelledOrder = Order::query()->create([
            'code' => 'ON-UX-CANCELLED',
            'channel' => 'ONLINE',
            'fulfilment_type' => 'DELIVERY',
            'customer_id' => $customer->id,
            'is_walk_in' => false,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'customer_group_id' => $retailGroupId,
            'customer_group_code' => 'RETAIL',
            'customer_group_name' => 'Khách lẻ',
            'price_list_code' => 'RETAIL',
            'price_list_name' => 'Giá bán lẻ',
            'payment_method_code' => 'COD',
            'status' => OrderStatus::CANCELLED,
            'payment_status' => OrderPaymentStatus::UNPAID,
            'inventory_status' => 'RELEASED',
            'debt_status' => 'NONE',
            'items_subtotal' => '50000.00',
            'items_discount_total' => '0.00',
            'order_discount_amount' => '0.00',
            'shipping_fee' => '0.00',
            'grand_total' => '50000.00',
            'paid_amount' => '0.00',
            'ordered_at' => now(),
        ]);

        // Consistent sticky sidebar across all account pages + logged-in wishlist
        foreach ([
            route('account.index'),
            route('account.orders.index'),
            route('account.orders.show', $completedOrder->id),
            route('account.password'),
            route('wishlist.index'),
        ] as $url) {
            $this->actingAs($customer, 'customer')
                ->get($url)
                ->assertOk()
                ->assertSee('data-account-sidebar', false)
                ->assertSee('Nguyễn Văn UX')
                ->assertSee('Thông tin &amp; Địa chỉ', false)
                ->assertSee('Đơn hàng của tôi')
                ->assertSee('Sản phẩm yêu thích')
                ->assertSee('Đổi mật khẩu');
        }

        // Guest wishlist does NOT render customer account sidebar
        $this->app['auth']->guard('customer')->logout();
        $this->get(route('wishlist.index'))
            ->assertOk()
            ->assertDontSee('data-account-sidebar', false);

        // Color-coded status badges on Order History
        $this->actingAs($customer, 'customer')
            ->get(route('account.orders.index'))
            ->assertOk()
            ->assertSee('badge--success', false)
            ->assertSee('Hoàn tất')
            ->assertSee('Đã thanh toán')
            ->assertSee('badge--danger-soft', false)
            ->assertSee('Đã hủy')
            ->assertSee('badge--warning', false)
            ->assertSee('Chưa thanh toán');

        // Color-coded status badges on Order Detail
        $this->actingAs($customer, 'customer')
            ->get(route('account.orders.show', $cancelledOrder->id))
            ->assertOk()
            ->assertSee('badge--danger-soft', false)
            ->assertSee('badge--warning', false);

        // Color-coded status badges on Public Order Tracking
        $this->get(route('orders.track', ['code' => $completedOrder->code, 'phone' => $customer->phone]))
            ->assertOk()
            ->assertSee('badge--success', false)
            ->assertSee('Hoàn tất')
            ->assertSee('Đã thanh toán');
    }
}
