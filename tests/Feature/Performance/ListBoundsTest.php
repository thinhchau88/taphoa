<?php

declare(strict_types=1);

namespace Tests\Feature\Performance;

use App\Modules\Admin\Models\Admin;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Services\PromotionMapper;
use App\Modules\Sales\Contracts\StorefrontCatalogQuery;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CountsQueries;
use Tests\Support\PerfFixtures;
use Tests\TestCase;

/** Lists that used to load a whole table are now cut in SQL; results must be the same as before. */
class ListBoundsTest extends TestCase
{
    use CountsQueries;
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    private PerfFixtures $fx;

    /** @var list<array{product: int, variant: int, unit: int, carton: int}> */
    private array $products = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fx = new PerfFixtures;
        $category = $this->fx->category();
        for ($i = 0; $i < 30; $i++) {
            $this->products[] = $this->fx->product($category);
        }
        // Make the featured order differ from the id order.
        DB::table('products')->where('id', '>', 0)->update(['is_featured' => 0]);
        DB::table('products')->whereIn('slug', ['perf-3', 'perf-17', 'perf-9'])->update(['is_featured' => 1, 'featured_sort_order' => 5]);
        DB::table('products')->where('slug', 'perf-9')->update(['featured_sort_order' => 1]);
    }

    /**
     * @return list<int>
     */
    private function ids(array $page): array
    {
        return array_map(fn ($card): int => $card->product->id, $page['items']);
    }

    public function test_catalog_sql_paging_returns_the_same_pages_as_pricing_everything(): void
    {
        $catalog = app(StorefrontCatalogQuery::class);

        foreach (['newest', 'featured'] as $sort) {
            for ($page = 1; $page <= 3; $page++) {
                $fast = $catalog->filterCatalog(['sort' => $sort], null, $page, 12);
                // price_min = 0 is not a restriction but forces the legacy "price every product" path.
                $legacy = $catalog->filterCatalog(['sort' => $sort, 'price_min' => 0], null, $page, 12);

                $this->assertSame($this->ids($legacy), $this->ids($fast), "sort={$sort} page={$page}");
                $this->assertSame($legacy['total'], $fast['total']);
                $this->assertSame($legacy['last_page'], $fast['last_page']);
                $this->assertSame($legacy['page'], $fast['page']);
            }
        }

        $featured = $catalog->filterCatalog(['sort' => 'featured'], null, 1, 12);
        $this->assertSame(['perf-9', 'perf-17', 'perf-3'], array_map(fn ($c): string => $c->product->slug, array_slice($featured['items'], 0, 3)));
    }

    public function test_catalog_page_clamps_and_prices_only_the_cards_on_the_page(): void
    {
        $catalog = app(StorefrontCatalogQuery::class);

        $beyond = $catalog->filterCatalog([], null, 99, 12);
        $this->assertSame(3, $beyond['last_page']);
        $this->assertSame(3, $beyond['page']);
        $this->assertCount(6, $beyond['items']); // 30 products = 12 + 12 + 6

        $priceReads = 0;
        DB::listen(function ($q) use (&$priceReads): void {
            if (str_contains($q->sql, 'from `price_list_items`')) {
                $priceReads++;
            }
        });
        $catalog->filterCatalog([], null, 1, 12);
        $this->assertSame(12, $priceReads, 'one price read per card on the page, not per product in the shop');
    }

    public function test_home_and_product_detail_price_only_the_cards_they_show(): void
    {
        $priceReads = 0;
        DB::listen(function ($q) use (&$priceReads): void {
            if (str_contains($q->sql, 'from `price_list_items`')) {
                $priceReads++;
            }
        });

        $this->get('/')->assertOk();
        $this->assertSame(11, $priceReads, '3 featured + 8 latest cards, not one per product in the shop (30)');

        $priceReads = 0;
        $this->get('/san-pham/'.DB::table('products')->orderBy('id')->value('slug'))->assertOk();
        // own unit prices (basis + carton = 2) + at most 4 related cards
        $this->assertLessThanOrEqual(6, $priceReads);
    }

    public function test_admin_product_list_is_paginated(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $this->actingAs($admin, 'admin');

        $first = app(ProductCatalog::class)->paginateAdmin([], 20);
        $this->assertSame(30, $first->total());
        $this->assertCount(20, $first->items());

        $html = $this->get('/admin/products')->assertOk()->getContent();
        $this->assertSame(20, substr_count($html, 'Chi tiết / Biến thể'));
        $this->assertStringContainsString('page=2', $html);
        $this->assertSame(10, substr_count($this->get('/admin/products?page=2')->assertOk()->getContent(), 'Chi tiết / Biến thể'));
    }

    public function test_customer_list_limit_is_applied_in_sql(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->fx->customer();
        }

        $directory = app(CustomerDirectory::class);
        $this->assertCount(5, $directory->listAll('perf', 5));
        $this->assertCount(12, $directory->listAll('perf'));
    }

    public function test_order_search_keeps_newest_first_ordering(): void
    {
        $customer = $this->fx->customer();
        $a = $this->fx->order($customer, $this->products[0], $this->products[1]);
        $b = $this->fx->order($customer, $this->products[0], $this->products[1]);
        $c = $this->fx->order($customer, $this->products[0], $this->products[1]);
        $d = $this->fx->order($customer, $this->products[0], $this->products[1]);
        // b is the newest, a and d share a timestamp (id breaks the tie), c is the oldest.
        DB::table('orders')->where('id', $b)->update(['ordered_at' => '2026-03-01 10:00:00']);
        DB::table('orders')->whereIn('id', [$a, $d])->update(['ordered_at' => '2026-02-01 10:00:00']);
        DB::table('orders')->where('id', $c)->update(['ordered_at' => '2026-01-01 10:00:00']);

        $orders = app(OrderDirectory::class);
        $plain = array_map(fn ($o): int => $o->id, $orders->paginate([], 20)->items());
        $searched = array_map(fn ($o): int => $o->id, $orders->paginate(['q' => 'DHP'], 20)->items());

        $this->assertSame([$b, $d, $a, $c], $plain);
        $this->assertSame($plain, $searched, 'text search must order exactly like the unfiltered list');
    }

    public function test_promotion_mapper_batches_its_lookups(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->fx->promotion();
        }
        DB::table('promotion_customer_groups')->insert(['promotion_id' => Promotion::query()->min('id'), 'customer_group_id' => 2]);

        $promotions = Promotion::query()->orderBy('id')->get();
        $mapper = app(PromotionMapper::class);

        $many = null;
        $count = $this->countQueries(function () use ($mapper, $promotions, &$many): void {
            $many = $mapper->mapMany($promotions);
        });
        $this->assertSame(2, $count, 'one query for targets, one for customer groups');

        $this->assertEquals(
            $promotions->map(fn (Promotion $p) => $mapper->map($p))->all(),
            $many,
        );
        $this->assertSame([2], $many[0]->customerGroupIds);
    }
}
