<?php

declare(strict_types=1);

namespace Tests\Feature\Report;

use App\Modules\Admin\Contracts\AdminManager;
use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Report\Contracts\DashboardMetrics;
use App\Modules\Report\DTOs\DateRange;
use App\Modules\Report\Reports\ReportFilters;
use App\Modules\Report\Services\ReportCatalog;
use App\Modules\Report\Services\ReportRunner;
use App\Modules\Role\Models\Permission;
use App\Modules\Role\Models\Role;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\DTOs\SaleLineInput;
use App\Modules\Sales\DTOs\SalePaymentInput;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use App\Shared\Audit\AuditLogger;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Dashboard, financial and inventory reports and CSV exports.
 *
 * Scenario (all dated today, shop time):
 *  - Product A: price 100,000, batch cost 65,000, 30 in stock (expires in 8 months).
 *  - Product B: price 50,000, batch cost 30,000, 5 in stock (expires in 10 days).
 *  1. POS walk-in cash: 2 x A                          net 200,000  cogs 130,000
 *  2. POS credit customer: 1 x A + 1 x B,
 *     50,000 cash + 100,000 on credit                  net 150,000  cogs  95,000
 *  3. POS walk-in cash: 1 x B, then cancelled          excluded from revenue
 *  4. ONLINE COD delivered: 3 x B + 15,000 shipping    net 150,000  cogs  90,000  shipping 15,000
 *  5. Debt repayment of 40,000 cash by the credit customer (not revenue).
 */
class ReportTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    private Admin $super;

    private int $unitA;

    private int $unitB;

    private int $creditCustomerId;

    private int $onlineOrderId;

    protected function setUp(): void
    {
        parent::setUp();
        // The export route is throttled (10/min); these tests loop over every report, so throttling is bypassed here.
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->buildScenario();
    }

    private function buildScenario(): void
    {
        $this->super = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $shopNow = app(BusinessTime::class)->toDisplay(app(BusinessTime::class)->now());
        $this->unitA = $this->product('REP-A', 'Bánh quy A', 100000, 65000, 30, $shopNow->addMonths(8)->toDateString());
        $this->unitB = $this->product('REP-B', 'Kẹo B', 50000, 30000, 5, $shopNow->addDays(10)->toDateString());

        /** @var SaleCheckout $sales */
        $sales = app(SaleCheckout::class);
        $walkIn = app(CustomerDirectory::class)->walkIn();

        /** @var CustomerAccountService $customers */
        $customers = app(CustomerAccountService::class);
        $credit = $customers->register('Khách nợ C', '0944556677', null, 'Secret123!');
        $customers->setCreditEnabled($credit->id, true, $this->super->id, $this->super->name);
        $this->creditCustomerId = $credit->id;
        $online = $customers->register('Khách online D', '0955667788', null, 'Secret123!');

        $sales->placePosOrder($this->pos($walkIn->id, [new SaleLineInput($this->unitA, 2)], [new SalePaymentInput('CASH', '200000')], 'rep-1'));
        $sales->placePosOrder($this->pos($credit->id, [new SaleLineInput($this->unitA, 1), new SaleLineInput($this->unitB, 1)], [
            new SalePaymentInput('CASH', '50000'), // remaining 100,000 goes on credit
        ], 'rep-2'));

        $cancelled = $sales->placePosOrder($this->pos($walkIn->id, [new SaleLineInput($this->unitB, 1)], [new SalePaymentInput('CASH', '50000')], 'rep-3'));
        $sales->cancelOrder($cancelled->id, 'Khách đổi ý', AuditLogger::ACTOR_ADMIN, $this->super->id, $this->super->name);

        $order = $sales->placeOnlineOrder(new PlaceSaleRequest(
            channel: OrderChannel::ONLINE,
            fulfilmentType: FulfilmentType::DELIVERY,
            customerId: $online->id,
            paymentMethodCode: 'COD',
            lines: [new SaleLineInput($this->unitB, 3)],
            shippingFee: '15000',
            deliveryRecipientName: 'Khách online D',
            deliveryPhone: '0955667788',
            deliveryAddress: '1 Lê Lợi',
            idempotencyKey: 'rep-online',
        ));
        foreach ([OrderStatus::CONFIRMED, OrderStatus::SHIPPING, OrderStatus::COMPLETED] as $status) {
            $sales->transitionOrder($order->id, $status, $this->super->id, $this->super->name);
        }
        $this->onlineOrderId = $order->id;

        app(CreditLedger::class)->recordRepayment($credit->id, 'CASH', '40000', actorAdminId: $this->super->id, actorName: $this->super->name);
    }

    private function product(string $sku, string $name, int $price, int $cost, int $qty, string $expires): int
    {
        $categories = app(CategoryCatalog::class);
        $products = app(ProductCatalog::class);

        $category = $categories->create(['name' => 'Danh mục '.$sku], $this->super->id, $this->super->name);
        $product = $products->createProduct([
            'name' => $name,
            'category_id' => $category->id,
            'product_type' => 'SIMPLE',
            'sku' => $sku,
            'status' => 'ACTIVE',
        ], $this->super->id, $this->super->name);
        $unitId = $product->variants[0]->units[0]->id;

        app(PriceListDirectory::class)->setPrice(
            priceListId: PriceList::query()->where('is_base', true)->sole()->id,
            variantUnitId: $unitId,
            minQuantity: 1,
            priceAmount: $price,
            reason: 'Giá bán',
            actorAdminId: $this->super->id,
            actorName: $this->super->name,
        );

        $supplier = app(SupplierDirectory::class)->create(['name' => 'NCC '.$sku, 'phone' => '0901'.random_int(100000, 999999)], $this->super->id, $this->super->name);
        app(GoodsReceiptPort::class)->createAndPostReceipt(
            items: [['variant_unit_id' => $unitId, 'quantity' => $qty, 'unit_cost' => $cost, 'batch_code' => 'LOT-'.$sku, 'expires_on' => $expires]],
            supplierId: $supplier->id,
            actorAdminId: $this->super->id,
            actorName: $this->super->name,
        );

        return $unitId;
    }

    /**
     * @param  list<SaleLineInput>  $lines
     * @param  list<SalePaymentInput>  $payments
     */
    private function pos(int $customerId, array $lines, array $payments, string $key): PlaceSaleRequest
    {
        return new PlaceSaleRequest(
            channel: OrderChannel::POS,
            fulfilmentType: FulfilmentType::COUNTER,
            customerId: $customerId,
            paymentMethodCode: 'CASH',
            lines: $lines,
            payments: $payments,
            idempotencyKey: $key,
            actorAdminId: $this->super->id,
            actorName: $this->super->name,
        );
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions, string $email): Admin
    {
        $role = Role::query()->create(['code' => 'T_'.strtoupper(substr(md5($email), 0, 8)), 'name' => 'Test '.$email, 'is_system' => false]);
        foreach (Permission::query()->whereIn('code', $permissions)->get() as $permission) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $permission->id, 'created_at' => now()]);
        }
        $data = app(AdminManager::class)->createManager('Tester', $email, null, 'Secret123!', [$role->id], null, $this->super->id, $this->super->name);

        return Admin::query()->findOrFail($data->id);
    }

    private function seededAdmin(string $roleCode, string $email): Admin
    {
        $role = Role::query()->where('code', $roleCode)->sole();
        $data = app(AdminManager::class)->createManager('Tester', $email, null, 'Secret123!', [$role->id], null, $this->super->id, $this->super->name);

        return Admin::query()->findOrFail($data->id);
    }

    private function filters(?string $channel = null, ?string $q = null, ?int $days = null, ?string $type = null): ReportFilters
    {
        return new ReportFilters(DateRange::default(app(BusinessTime::class)), channel: $channel, q: $q, type: $type, days: $days);
    }

    /**
     * @return list<object>
     */
    private function rows(string $key, ?ReportFilters $filters = null): array
    {
        $definition = app(ReportCatalog::class)->find($key);
        $this->assertNotNull($definition, "Unknown report {$key}");

        return ($definition->query)($filters ?? $this->filters())->get()->all();
    }

    /**
     * @return array<string, string>
     */
    private function totals(string $key, ?ReportFilters $filters = null): array
    {
        $definition = app(ReportCatalog::class)->find($key);
        $this->assertNotNull($definition);

        return app(ReportRunner::class)->totals($definition, $filters ?? $this->filters());
    }

    // ---------------------------------------------------------------- dashboard

    public function test_dashboard_calculations(): void
    {
        $data = app(DashboardMetrics::class)->snapshot(DateRange::default(app(BusinessTime::class)), true, true, true, true);

        $fin = $data->financial;
        $this->assertNotNull($fin);
        $this->assertSame('500000.00', $fin['net_revenue']);
        $this->assertSame('350000.00', $fin['pos_revenue']);
        $this->assertSame('150000.00', $fin['online_revenue']);
        $this->assertSame('315000.00', $fin['cogs']);
        $this->assertSame('185000.00', $fin['gross_profit']);
        $this->assertSame('37.00', $fin['margin_percent']);
        $this->assertSame('15000.00', $fin['shipping_income']);
        $this->assertSame(3, $fin['completed_orders']);

        // Cash: 200,000 + 50,000 + 50,000 (cancelled sale, refund still owed) on sales; 40,000 on debt; no refund paid out yet.
        $this->assertSame('300000.00', $fin['collected_sales']);
        $this->assertSame('40000.00', $fin['collected_debt']);
        $this->assertSame('0.00', $fin['refunds_paid']);
        $this->assertSame('340000.00', $fin['net_collected']);

        $this->assertSame(['outstanding_debt' => '60000.00', 'debtors' => 1], $data->debt);
        $this->assertSame(['placed' => 3, 'cancelled' => 1, 'online' => 1, 'pos' => 2], $data->orders);
        $this->assertSame(2, $data->customers['total'] ?? null);
        $this->assertSame(1, $data->stock['low_stock'] ?? null);
        $this->assertSame(1, $data->stock['expiring'] ?? null);
        $this->assertSame(0, $data->stock['expired'] ?? null);
        $this->assertNotSame([], $data->revenueSeries);
        $this->assertSame('500000.00', $data->revenueSeries[0]['revenue']);
    }

    public function test_dashboard_page_renders_for_admin_and_respects_date_filter(): void
    {
        $this->actingAs($this->super, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(Money::of(500000)->format())
            ->assertSee(Money::of(185000)->format())
            ->assertSee(Money::of(60000)->format())
            ->assertSee('<svg', false);

        $this->get(route('admin.dashboard', ['from' => '2020-01-01', 'to' => '2020-01-31']))
            ->assertOk()
            ->assertDontSee(Money::of(500000)->format());

        // Invalid dates fall back to the current month instead of failing.
        $this->get(route('admin.dashboard', ['from' => 'abc', 'to' => '2020-13-45']))->assertOk()->assertSee(Money::of(500000)->format());
    }

    public function test_dashboard_hides_sections_the_viewer_may_not_see(): void
    {
        $cashier = $this->seededAdmin(Role::CODE_CASHIER, 'cashier-dash@taphoa.local');

        $this->actingAs($cashier, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Tổng doanh thu thuần')
            ->assertDontSee('Công nợ phải thu')
            ->assertDontSee('Cảnh báo kho');

        $warehouse = $this->seededAdmin(Role::CODE_WAREHOUSE, 'wh-dash@taphoa.local');
        $this->actingAs($warehouse, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Cảnh báo kho')
            ->assertDontSee('Lợi nhuận gộp');
    }

    // ---------------------------------------------------------------- financial reports

    public function test_revenue_excludes_cancelled_orders_and_debt_collection(): void
    {
        $totals = $this->totals('revenue');

        $this->assertSame('500000.00', $totals['net_revenue']);
        $this->assertSame('500000.00', $totals['gross_sales']);
        $this->assertSame('15000.00', $totals['shipping_income']);
        $this->assertSame('3', $totals['orders_count']);

        // The 40,000 repayment is cash collected, not sales.
        $payments = $this->totals('payments');
        $this->assertSame('40000.00', $payments['debt_in']);
        $this->assertSame('300000.00', $payments['sales_in']);

        $rows = $this->rows('revenue');
        $this->assertCount(1, $rows);
        $this->assertSame(app(BusinessTime::class)->businessDate(), $rows[0]->day);
    }

    public function test_revenue_channel_filter_and_date_range(): void
    {
        $this->assertSame('150000.00', $this->totals('revenue', $this->filters('ONLINE'))['net_revenue']);
        $this->assertSame('350000.00', $this->totals('revenue', $this->filters('POS'))['net_revenue']);

        $past = new ReportFilters(new DateRange('2020-01-01', '2020-01-31', app(BusinessTime::class)));
        $this->assertSame([], $this->rows('revenue', $past));
        $this->assertSame('0.00', $this->totals('revenue', $past)['net_revenue']);
    }

    public function test_returns_reduce_net_revenue(): void
    {
        DB::table('orders')->where('id', $this->onlineOrderId)->update(['returned_amount' => 50000]);

        $totals = $this->totals('revenue');
        $this->assertSame('450000.00', $totals['net_revenue']);
        $this->assertSame('50000.00', $totals['returned']);
        $this->assertSame('135000.00', $this->totals('gross-profit')['gross_profit']);
    }

    public function test_gross_profit_uses_order_cost_snapshots_not_current_cost(): void
    {
        // Raising today's product cost must not change the profit of sales already made.
        DB::table('product_variant_units')->update(['default_purchase_cost' => 999999]);
        DB::table('inventory_stocks')->update(['average_unit_cost' => 999999, 'last_unit_cost' => 999999]);

        $totals = $this->totals('gross-profit');
        $this->assertSame('500000.00', $totals['net_revenue']);
        $this->assertSame('315000.00', $totals['cogs']);
        $this->assertSame('185000.00', $totals['gross_profit']);
        $this->assertSame('37.00', $totals['margin']);

        $cogs = $this->totals('cogs');
        $this->assertSame('315000.00', $cogs['cogs']);
        $this->assertCount(3, $this->rows('cogs'));
    }

    public function test_product_category_group_and_channel_reports(): void
    {
        $products = collect($this->rows('product-sales'))->keyBy('product');
        $this->assertSame('3', (string) $products['Bánh quy A']->quantity);
        $this->assertSame('300000.00', (string) $products['Bánh quy A']->net_revenue);
        $this->assertSame('105000.00', (string) $products['Bánh quy A']->gross_profit);
        $this->assertSame('4', (string) $products['Kẹo B']->quantity);
        $this->assertSame('200000.00', (string) $products['Kẹo B']->net_revenue);
        $this->assertSame('80000.00', (string) $products['Kẹo B']->gross_profit);

        $categories = collect($this->rows('category-sales'))->keyBy('category');
        $this->assertSame('300000.00', (string) $categories['Danh mục REP-A']->net_revenue);
        $this->assertSame('200000.00', (string) $categories['Danh mục REP-B']->net_revenue);

        $this->assertSame('500000.00', $this->totals('customer-groups')['net_revenue']);
        $this->assertNotEmpty($this->rows('customer-groups'));

        $channels = collect($this->rows('channels'))->keyBy('channel');
        $this->assertSame('350000.00', (string) $channels['POS']->net_revenue);
        $this->assertSame('150000.00', (string) $channels['ONLINE']->net_revenue);
        $this->assertSame('1', (string) $channels['ONLINE']->orders_count);
    }

    public function test_debt_and_refund_reports(): void
    {
        $debt = $this->rows('debt');
        $this->assertCount(1, $debt);
        $this->assertSame('60000.00', (string) $debt[0]->balance);
        $this->assertSame('0944556677', $debt[0]->phone);
        $this->assertSame('60000.00', $this->totals('debt')['balance']);
        $this->assertSame('60000.00', (string) $debt[0]->age_0_30);

        $extra = app(ReportCatalog::class)->find('debt')?->extra;
        $this->assertNotNull($extra);
        $period = $extra($this->filters());
        $this->assertSame('100000.00', $period['Nợ phát sinh trong kỳ']);
        $this->assertSame('40000.00', $period['Đã thu nợ trong kỳ']);

        $refunds = $this->rows('refunds');
        $this->assertCount(1, $refunds);
        $this->assertSame('50000.00', (string) $refunds[0]->amount);
        $this->assertSame('50000.00', (string) $refunds[0]->remaining);
    }

    // ---------------------------------------------------------------- inventory reports

    public function test_inventory_reports(): void
    {
        $stock = collect($this->rows('stock-on-hand'))->keyBy('product');
        $this->assertSame(27, (int) $stock['Bánh quy A']->on_hand);
        $this->assertSame(1, (int) $stock['Kẹo B']->on_hand);
        $this->assertSame('1755000.00', (string) $stock['Bánh quy A']->total_cost);

        // Valuation = sum of batch balance cost = 27 x 65,000 + 1 x 30,000.
        $this->assertSame('1785000.00', $this->totals('stock-valuation')['total_cost']);

        $batches = collect($this->rows('batches'))->pluck('batch_code')->all();
        $this->assertContains('LOT-REP-A', $batches);
        $this->assertContains('LOT-REP-B', $batches);

        $low = $this->rows('low-stock');
        $this->assertCount(1, $low);
        $this->assertSame('Kẹo B', $low[0]->product);

        $expiry = $this->rows('expiry');
        $this->assertCount(1, $expiry);
        $this->assertSame('LOT-REP-B', $expiry[0]->batch_code);
        $this->assertSame('Cận hạn', $expiry[0]->state);
        $this->assertSame(10, (int) $expiry[0]->days_left);
        $this->assertSame([], $this->rows('expiry', $this->filters(days: 5)));
        $this->assertCount(2, $this->rows('expiry', $this->filters(days: 400)));
    }

    public function test_inventory_movement_report_filters_by_type_and_search(): void
    {
        $receipts = $this->rows('movements', $this->filters(type: 'RECEIPT'));
        $this->assertCount(2, $receipts);

        $issues = $this->rows('movements', $this->filters(q: 'Kẹo B', type: 'SALE_ISSUE'));
        $this->assertNotEmpty($issues);
        foreach ($issues as $row) {
            $this->assertSame('Kẹo B', $row->product);
            $this->assertLessThan(0, (int) $row->on_hand_change);
        }
    }

    // ---------------------------------------------------------------- RBAC

    /**
     * @return array<string, list<string>>
     */
    private function reportKeys(): array
    {
        return [
            'financial' => ['revenue', 'gross-profit', 'cogs', 'payments', 'debt', 'refunds', 'product-sales', 'category-sales', 'customer-groups', 'channels'],
            'inventory' => ['stock-on-hand', 'stock-valuation', 'batches', 'expiry', 'low-stock', 'movements'],
        ];
    }

    public function test_guests_are_redirected_from_every_report_route(): void
    {
        $this->get(route('admin.reports.index'))->assertRedirect(route('admin.login'));
        foreach ([...$this->reportKeys()['financial'], ...$this->reportKeys()['inventory']] as $key) {
            $this->get(route('admin.reports.show', $key))->assertRedirect(route('admin.login'));
            $this->get(route('admin.reports.export', $key))->assertRedirect(route('admin.login'));
        }
    }

    public function test_cashier_cannot_open_any_report_or_export(): void
    {
        $cashier = $this->seededAdmin(Role::CODE_CASHIER, 'cashier-rep@taphoa.local');
        $this->actingAs($cashier, 'admin');

        $this->get(route('admin.reports.index'))->assertForbidden();
        foreach ([...$this->reportKeys()['financial'], ...$this->reportKeys()['inventory']] as $key) {
            $this->get(route('admin.reports.show', $key))->assertForbidden();
            $this->get(route('admin.reports.export', $key))->assertForbidden();
        }
    }

    public function test_warehouse_sees_inventory_reports_only_and_cannot_export_without_permission(): void
    {
        $warehouse = $this->seededAdmin(Role::CODE_WAREHOUSE, 'wh-rep@taphoa.local');
        $this->actingAs($warehouse, 'admin');

        $this->get(route('admin.reports.index'))->assertOk()->assertSee('Tồn kho hiện tại')->assertDontSee('Doanh thu theo ngày');
        foreach ($this->reportKeys()['inventory'] as $key) {
            $this->get(route('admin.reports.show', $key))->assertOk();
            $this->get(route('admin.reports.export', $key))->assertForbidden(); // no report.export
        }
        foreach ($this->reportKeys()['financial'] as $key) {
            $this->get(route('admin.reports.show', $key))->assertForbidden();
        }
    }

    public function test_accountant_sees_financial_reports_only_and_can_export_them(): void
    {
        $accountant = $this->seededAdmin(Role::CODE_ACCOUNTANT, 'acc-rep@taphoa.local');
        $this->actingAs($accountant, 'admin');

        foreach ($this->reportKeys()['financial'] as $key) {
            $this->get(route('admin.reports.show', $key))->assertOk();
            $this->get(route('admin.reports.export', $key))->assertOk();
        }
        foreach ($this->reportKeys()['inventory'] as $key) {
            $this->get(route('admin.reports.show', $key))->assertForbidden();
            $this->get(route('admin.reports.export', $key))->assertForbidden(); // report.export alone is not enough
        }
    }

    public function test_manager_and_super_admin_open_and_export_everything(): void
    {
        $manager = $this->seededAdmin(Role::CODE_MANAGER, 'mgr-rep@taphoa.local');

        foreach ([$manager, $this->super] as $admin) {
            $this->actingAs($admin, 'admin');
            $this->get(route('admin.reports.index'))->assertOk();
            foreach ([...$this->reportKeys()['financial'], ...$this->reportKeys()['inventory']] as $key) {
                $this->get(route('admin.reports.show', $key))->assertOk();
                $this->get(route('admin.reports.export', $key))->assertOk();
            }
        }
    }

    public function test_unknown_report_is_not_found(): void
    {
        $this->actingAs($this->super, 'admin')->get(route('admin.reports.show', 'nope'))->assertNotFound();
    }

    // ---------------------------------------------------------------- search & filters in the UI

    public function test_report_page_search_and_filters(): void
    {
        $this->actingAs($this->super, 'admin');

        $this->get(route('admin.reports.show', ['key' => 'product-sales', 'q' => 'Kẹo']))
            ->assertOk()->assertSee('Kẹo B')->assertDontSee('Bánh quy A');

        $this->get(route('admin.reports.show', ['key' => 'revenue', 'channel' => 'ONLINE']))
            ->assertOk()->assertSee(Money::of(150000)->format());

        // A filter the report does not support is ignored, never applied.
        $this->get(route('admin.reports.show', ['key' => 'channels', 'channel' => 'ONLINE']))
            ->assertOk()->assertSee(Money::of(350000)->format());
    }

    // ---------------------------------------------------------------- exports

    /**
     * @return list<list<string|null>>
     */
    private function csvRows(string $content): array
    {
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content, 'CSV must start with a UTF-8 BOM');
        $lines = preg_split('/\r\n|\n/', trim(substr($content, 3))) ?: [];

        return array_map(fn (string $l): array => str_getcsv($l, ',', '"', '\\'), $lines);
    }

    public function test_export_revenue_csv_headers_and_content(): void
    {
        $response = $this->actingAs($this->super, 'admin')->get(route('admin.reports.export', 'revenue'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('bao-cao-revenue-', (string) $response->headers->get('Content-Disposition'));

        $rows = $this->csvRows($response->streamedContent());
        $this->assertSame(['Ngày', 'Số đơn', 'Doanh số gộp', 'Giảm giá', 'Trả hàng', 'Doanh thu thuần', 'Thu phí giao hàng'], $rows[0]);
        $this->assertCount(2, $rows);
        $this->assertSame(['3', '500000', '0', '0', '500000', '15000'], array_slice($rows[1], 1));
        $this->assertSame(app(BusinessTime::class)->businessDate(), $rows[1][0]);
    }

    public function test_export_respects_filters_and_is_audited(): void
    {
        $response = $this->actingAs($this->super, 'admin')->get(route('admin.reports.export', ['key' => 'revenue', 'channel' => 'ONLINE']));
        $rows = $this->csvRows($response->streamedContent());
        $this->assertSame('150000', $rows[1][5]);

        $this->assertDatabaseHas('audit_logs', ['module' => 'Report', 'action' => 'report.exported', 'actor_id' => $this->super->id]);
    }

    public function test_export_masks_customer_contacts_without_customer_view(): void
    {
        $limited = $this->adminWith(['report.view', 'report.financial', 'report.export'], 'limited@taphoa.local');
        $rows = $this->csvRows($this->actingAs($limited, 'admin')->get(route('admin.reports.export', 'debt'))->streamedContent());
        $phoneIndex = array_search('Điện thoại', $rows[0], true);
        $this->assertNotFalse($phoneIndex);
        $this->assertSame('*******677', $rows[1][$phoneIndex]);

        // The on-screen report is masked the same way.
        $this->get(route('admin.reports.show', 'debt'))->assertOk()->assertSee('*******677')->assertDontSee('0944556677');

        $manager = $this->seededAdmin(Role::CODE_MANAGER, 'mgr-mask@taphoa.local');
        $rows = $this->csvRows($this->actingAs($manager, 'admin')->get(route('admin.reports.export', 'debt'))->streamedContent());
        $this->assertSame('0944556677', $rows[1][$phoneIndex]);
    }

    public function test_export_requires_export_permission_even_when_viewing_is_allowed(): void
    {
        $viewer = $this->adminWith(['report.view', 'report.financial'], 'viewer@taphoa.local');
        $this->actingAs($viewer, 'admin');

        $this->get(route('admin.reports.show', 'revenue'))->assertOk()->assertDontSee('Xuất CSV');
        $this->get(route('admin.reports.export', 'revenue'))->assertForbidden();
    }

    public function test_export_neutralises_spreadsheet_formulas(): void
    {
        $runner = app(ReportRunner::class);
        $this->assertSame("'=1+1", $runner->csv('=1+1', 'text'));
        $this->assertSame("'+84123", $runner->csv('+84123', 'text'));
        $this->assertSame("'-2+3", $runner->csv('-2+3', 'text'));
        $this->assertSame("'@SUM(A1)", $runner->csv('@SUM(A1)', 'text'));
        $this->assertSame('Bình thường', $runner->csv('Bình thường', 'text'));
        $this->assertSame('-50000', $runner->csv('-50000.00', 'money'), 'negative numbers stay numeric');

        // End to end: a product whose name is a formula.
        DB::table('order_items')->where('product_name', 'Kẹo B')->update(['product_name' => '=HYPERLINK("http://evil.test","x")']);

        $rows = $this->csvRows($this->actingAs($this->super, 'admin')->get(route('admin.reports.export', 'product-sales'))->streamedContent());
        $names = array_column($rows, 0);
        $this->assertContains("'=HYPERLINK(\"http://evil.test\",\"x\")", $names);
        foreach ($names as $name) {
            $this->assertStringStartsNotWith('=', (string) $name);
        }
    }

    public function test_inventory_export_contains_stock_rows(): void
    {
        $rows = $this->csvRows($this->actingAs($this->super, 'admin')->get(route('admin.reports.export', 'stock-valuation'))->streamedContent());
        $this->assertSame(['Danh mục', 'Sản phẩm', 'Số lô còn hàng', 'Giá trị tồn'], $rows[0]);
        $this->assertCount(3, $rows);
        $this->assertSame('1755000', $rows[1][3]); // largest value first
    }
}
