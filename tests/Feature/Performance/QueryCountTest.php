<?php

declare(strict_types=1);

namespace Tests\Feature\Performance;

use App\Modules\Admin\Models\Admin;
use App\Modules\Customer\Models\Customer;
use App\Modules\Report\Services\ReportCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\CountsQueries;
use Tests\Support\PerfFixtures;
use Tests\TestCase;

/**
 * N+1 guard. Every page is requested twice, with a small and then a large data set (the large one
 * fills a page: >12 storefront cards, >20 admin rows). The number of SQL statements must not grow
 * with the number of rows rendered: a query per row would show up as `large > small`.
 *
 * Run on its own database: DB_DATABASE=taphoa_test_perf php artisan test tests/Feature/Performance
 */
class QueryCountTest extends TestCase
{
    use CountsQueries;
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    private PerfFixtures $fx;

    /** @var list<array{product: int, variant: int, unit: int, carton: int}> */
    private array $products = [];

    private int $me;

    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fx = new PerfFixtures;
        $this->categoryId = $this->fx->category();
        $this->me = $this->fx->customer(withCredit: true);
    }

    private function firstProductSlug(): string
    {
        // Fixture slugs are perf-<running id>, so look the first one up instead of guessing.
        return (string) DB::table('products')->orderBy('id')->value('slug');
    }

    /** Adds $n products, customers and orders (and one of every other list row) on top of what exists. */
    private function grow(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->products[] = $this->fx->product($this->categoryId);
        }
        $count = count($this->products);
        for ($i = 0; $i < $n; $i++) {
            $customer = $i % 2 === 0 ? $this->me : $this->fx->customer(withCredit: $i % 3 === 0);
            $a = $this->products[($count - 1 - $i) % $count];
            $b = $this->products[($count - 2 - $i + $count) % $count];
            $orderId = $this->fx->order($customer, $a, $b, $i % 2 === 0 ? 'ONLINE' : 'POS');
            $this->fx->notificationLog($orderId);
            $this->fx->bankTransaction($orderId);
            $this->fx->promotion();
            $this->fx->cartLine($this->me, $this->products[$count - $n + $i]['unit']);
        }
    }

    /**
     * @param  array<string, array{0: string, 1: string, 2?: array{rows: int, perRow: int}}>  $pages  label => [guard, url]
     * @return array<string, array{status: int, queries: int}>
     */
    private function measure(array $pages): array
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $customer = Customer::query()->findOrFail($this->me);
        $result = [];
        foreach ($pages as $label => [$guard, $url]) {
            $url = str_replace('{first-product}', $this->firstProductSlug(), $url);
            $this->flushSession();
            Auth::guard('admin')->forgetUser();
            Auth::guard('customer')->forgetUser();
            $auth = fn () => match ($guard) {
                'admin' => $this->actingAs($admin, 'admin'),
                'customer' => $this->actingAs($customer, 'customer'),
                default => $this,
            };
            $auth()->get($url); // warm-up: route/config/permission caches settle, so both runs are steady state
            $status = 0;
            $count = $this->countQueries(function () use ($auth, $url, &$status): void {
                $status = $auth()->get($url)->getStatusCode();
            });
            $result[$label] = ['status' => $status, 'queries' => $count];
        }

        return $result;
    }

    /**
     * A page may carry a third element ['rows' => extra rows rendered large vs small, 'perRow' => queries per
     * extra row] for the few per-row costs that live in financial/inventory code this phase must not change
     * (PricingService::resolve = customer group + price list + price item lookups; stock availability).
     * Those pages are still bounded: growth must not exceed rows x perRow.
     *
     * @param  array<string, array{0: string, 1: string, 2?: array{rows: int, perRow: int}}>  $pages
     */
    private function assertQueryCountsFlat(array $pages): void
    {
        $this->grow(2);
        $small = $this->measure($pages);
        $this->grow(23);
        $large = $this->measure($pages);

        $offenders = [];
        foreach ($pages as $label => $page) {
            $url = $page[1];
            $allowance = isset($page[2]) ? $page[2]['rows'] * $page[2]['perRow'] : 0;
            if ($large[$label]['status'] !== 200 || $small[$label]['status'] !== 200) {
                $offenders[$label] = "HTTP {$small[$label]['status']}/{$large[$label]['status']} for {$url}";
            } elseif ($large[$label]['queries'] > $small[$label]['queries'] + $allowance) {
                $offenders[$label] = "queries grew {$small[$label]['queries']} -> {$large[$label]['queries']} (allowed +{$allowance}) for {$url}";
            }
        }

        $this->assertSame([], $offenders, 'N+1 or failing pages: '.json_encode($offenders, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function test_storefront_pages_do_not_issue_a_query_per_row(): void
    {
        $price = 3; // PricingService::resolve: customer group + price list + price item
        $this->assertQueryCountsFlat([
            // 12 cards per page: 2 products -> 12 cards
            'catalog list' => ['none', '/san-pham', ['rows' => 10, 'perRow' => $price]],
            'catalog category filter' => ['none', '/san-pham?category_id='.$this->categoryId, ['rows' => 10, 'perRow' => $price]],
            'catalog search' => ['none', '/san-pham?q=sua', ['rows' => 10, 'perRow' => $price]],

            'home' => ['none', '/', ['rows' => 12, 'perRow' => $price]],
            'product detail' => ['none', '/san-pham/{first-product}', ['rows' => 3, 'perRow' => $price + 4]],
            'cart' => ['customer', '/gio-hang', ['rows' => 23, 'perRow' => 21]],
            'checkout page' => ['customer', '/thanh-toan', ['rows' => 23, 'perRow' => 21]],
            'account orders' => ['customer', '/account/orders'],
        ]);
    }

    public function test_catalog_price_sort_is_linear_in_the_catalogue_only_because_it_prices_every_product(): void
    {
        $this->grow(2);
        $small = $this->measure(['sort' => ['none', '/san-pham?sort=price_asc']]);
        $this->grow(13);
        $large = $this->measure(['sort' => ['none', '/san-pham?sort=price_asc']]);

        $this->assertSame(200, $large['sort']['status']);
        // 15 products vs 2: at most 3 price queries per extra product, never more.
        $this->assertLessThanOrEqual($small['sort']['queries'] + 13 * 3 + 2, $large['sort']['queries']);
    }

    public function test_admin_lists_do_not_issue_a_query_per_row(): void
    {
        $this->assertQueryCountsFlat([
            'orders' => ['admin', '/admin/orders'],
            'orders search' => ['admin', '/admin/orders?q=perf'],
            'customers' => ['admin', '/admin/customers'],
            'customers search' => ['admin', '/admin/customers?q=perf'],
            'products' => ['admin', '/admin/products'],
            'inventory' => ['admin', '/admin/inventory'],
            'inventory batches' => ['admin', '/admin/inventory/batches'],
            'inventory transactions' => ['admin', '/admin/inventory/transactions'],
            'inventory alerts' => ['admin', '/admin/inventory/alerts'],
            'payments' => ['admin', '/admin/payments'],
            'credit' => ['admin', '/admin/credit'],
            'notifications' => ['admin', '/admin/notifications'],
            'bank transactions' => ['admin', '/admin/bank-transactions'],
            'promotions' => ['admin', '/admin/promotions'],
            'goods receipts' => ['admin', '/admin/goods-receipts'],
            'price lists' => ['admin', '/admin/price-lists'],
        ]);
    }

    public function test_dashboard_does_not_issue_a_query_per_row(): void
    {
        $this->assertQueryCountsFlat([
            'dashboard' => ['admin', '/admin'],
            'pos index shell' => ['admin', '/pos/cart'],
        ]);
    }

    /**
     * POS search prices and stock-checks every result row (PricingService::resolve is a few queries per
     * unit, and pricing is financial logic this phase does not change), so its cost is linear in the
     * *capped* result size (40 items). This pins that bound: <= 8 queries per item plus a constant, and
     * it must not read the whole catalogue (the cap is applied in SQL, not after loading every product).
     */
    public function test_pos_product_search_cost_is_bounded_by_its_result_cap(): void
    {
        $this->grow(30); // 30 products x 2 units = 60 sellable units, more than the 40-item cap

        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $this->actingAs($admin, 'admin')->get('/pos/products?q=sua');
        $items = 0;
        $captured = $this->captureQueries(function () use (&$items): void {
            $items = count($this->get('/pos/products?q=sua')->assertOk()->json('data'));
        });

        $this->assertSame(40, $items, 'the 40-item cap fills when more than 40 sellable units match');
        $this->assertLessThanOrEqual(8 * 40 + 25, $captured['count'], "POS search used {$captured['count']} queries for {$items} items");
    }

    public function test_pos_customer_search_cost_is_bounded_by_its_result_cap(): void
    {
        $this->grow(30); // more than 20 customers

        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $this->actingAs($admin, 'admin')->get('/pos/customers?q=perf');
        $queries = $this->countQueries(fn () => $this->get('/pos/customers?q=perf')->assertOk());

        $this->assertLessThanOrEqual(3 * 20 + 10, $queries, "POS customer search used {$queries} queries");
    }

    public function test_every_report_does_not_issue_a_query_per_row(): void
    {
        $range = 'from='.gmdate('Y-m-d', time() - 30 * 86400).'&to='.gmdate('Y-m-d');
        $pages = [];
        foreach (array_keys(app(ReportCatalog::class)->all()) as $key) {
            $pages["report {$key}"] = ['admin', "/admin/reports/{$key}?{$range}"];
        }
        $this->assertGreaterThanOrEqual(16, count($pages));
        $this->assertQueryCountsFlat($pages);
    }
}
