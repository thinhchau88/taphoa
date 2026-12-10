<?php

namespace Tests\Feature\Pricing;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Contracts\PriceResolver;
use App\Modules\Pricing\DTOs\PriceQuery;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    private function createSampleUnitId(): int
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);

        $cat = $categories->create(['name' => 'Đồ khô'], $admin->id, $admin->name);
        $product = $products->createProduct([
            'name' => 'Mì gói Hảo Hảo',
            'category_id' => $cat->id,
            'product_type' => 'SIMPLE',
            'sku' => 'MI-HH-01',
            'status' => 'ACTIVE',
        ], $admin->id, $admin->name);

        return (int) $product->defaultVariant()?->basisUnit()?->id;
    }

    public function test_flexible_customer_group_and_price_list_assignment_and_quantity_tiers(): void
    {
        $unitId = $this->createSampleUnitId();
        /** @var PriceListDirectory $directory */
        $directory = app(PriceListDirectory::class);
        /** @var PriceResolver $resolver */
        $resolver = app(PriceResolver::class);
        /** @var CustomerAccountService $customerAccounts */
        $customerAccounts = app(CustomerAccountService::class);

        // Create a custom VIP price list and a custom VIP customer group (not hardcoded retail/wholesale)
        $vipList = $directory->createPriceList([
            'code' => 'VIP_LIST',
            'name' => 'Bảng giá VIP',
            'is_active' => true,
        ]);

        $vipGroup = $customerAccounts->createGroup(
            code: 'VIP',
            name: 'Khách VIP',
            description: 'Nhóm VIP',
            defaultPriceListId: $vipList->id,
        );

        $directory->setPrice($vipList->id, $unitId, 1, 4500);
        $directory->setPrice($vipList->id, $unitId, 10, 4000);
        $directory->setPrice($vipList->id, $unitId, 30, 3500);

        $vipCustomer = Customer::query()->create([
            'code' => 'KH-VIP-01',
            'customer_group_id' => $vipGroup->id,
            'name' => 'Khách VIP 1',
            'search_name' => 'khach vip 1',
            'phone' => '0901112233',
            'password' => 'Secret1234',
        ]);

        $res1 = $resolver->resolve(new PriceQuery($unitId, 1, $vipCustomer->id));
        $this->assertTrue($res1->found);
        $this->assertSame(4500, $res1->unitPrice?->amount());
        $this->assertSame(1, $res1->tierMinQuantity);

        $res15 = $resolver->resolve(new PriceQuery($unitId, 15, $vipCustomer->id));
        $this->assertSame(4000, $res15->unitPrice?->amount());
        $this->assertSame(10, $res15->tierMinQuantity);

        $res30 = $resolver->resolve(new PriceQuery($unitId, 30, $vipCustomer->id));
        $this->assertSame(3500, $res30->unitPrice?->amount());
        $this->assertSame(30, $res30->tierMinQuantity);
    }

    public function test_missing_price_and_expired_price_list_never_silently_use_another_group(): void
    {
        $unitId = $this->createSampleUnitId();
        /** @var PriceListDirectory $directory */
        $directory = app(PriceListDirectory::class);
        /** @var PriceResolver $resolver */
        $resolver = app(PriceResolver::class);

        $retailList = PriceList::query()->where('code', PriceList::CODE_RETAIL)->sole();
        $wholesaleList = PriceList::query()->where('code', PriceList::CODE_WHOLESALE)->sole();
        $wholesaleGroup = CustomerGroup::query()->where('code', CustomerGroup::CODE_WHOLESALE)->sole();

        // Set price ONLY on RETAIL list, NOT on WHOLESALE list
        $directory->setPrice($retailList->id, $unitId, 1, 5000);

        $wholesaleCustomer = Customer::query()->create([
            'code' => 'KH-WS-01',
            'customer_group_id' => $wholesaleGroup->id,
            'name' => 'Khách Sỉ 1',
            'search_name' => 'khach si 1',
            'phone' => '0902223344',
            'password' => 'Secret1234',
        ]);

        // Missing price in wholesale list must NOT silently return retail 5000!
        $missing = $resolver->resolve(new PriceQuery($unitId, 1, $wholesaleCustomer->id));
        $this->assertFalse($missing->found);
        $this->assertNull($missing->unitPrice);

        // Set wholesale price, then expire the wholesale price list
        $directory->setPrice($wholesaleList->id, $unitId, 1, 4200);
        $valid = $resolver->resolve(new PriceQuery($unitId, 1, $wholesaleCustomer->id));
        $this->assertTrue($valid->found);
        $this->assertSame(4200, $valid->unitPrice?->amount());

        $yesterday = app(BusinessTime::class)->now()->subDay()->setTimezone(config('shop.display_timezone'))->format('Y-m-d H:i:s');
        $twoDaysAgo = app(BusinessTime::class)->now()->subDays(2)->setTimezone(config('shop.display_timezone'))->format('Y-m-d H:i:s');

        $directory->updatePriceList($wholesaleList->id, [
            'name' => $wholesaleList->name,
            'starts_at' => $twoDaysAgo,
            'ends_at' => $yesterday,
            'is_active' => true,
        ]);

        $expired = $resolver->resolve(new PriceQuery($unitId, 1, $wholesaleCustomer->id));
        $this->assertFalse($expired->found);

        $this->expectException(BusinessException::class);
        $resolver->resolveOrFail(new PriceQuery($unitId, 1, $wholesaleCustomer->id));
    }

    public function test_invalid_quantity_ranges_are_rejected(): void
    {
        $unitId = $this->createSampleUnitId();
        /** @var PriceListDirectory $directory */
        $directory = app(PriceListDirectory::class);
        $retailList = PriceList::query()->where('code', PriceList::CODE_RETAIL)->sole();

        $directory->setPrice($retailList->id, $unitId, 1, 5000);

        // Higher tier (min_quantity 10) cannot have a higher price (6000) than lower tier (5000)
        $this->expectException(BusinessException::class);
        $directory->setPrice($retailList->id, $unitId, 10, 6000);
    }

    public function test_historical_pricing_independence(): void
    {
        $unitId = $this->createSampleUnitId();
        /** @var PriceListDirectory $directory */
        $directory = app(PriceListDirectory::class);
        /** @var PriceResolver $resolver */
        $resolver = app(PriceResolver::class);
        $retailList = PriceList::query()->where('code', PriceList::CODE_RETAIL)->sole();

        $t1 = CarbonImmutable::parse('2026-12-01 00:00:00', 'UTC');
        $t2 = CarbonImmutable::parse('2026-12-05 00:00:00', 'UTC');

        $directory->setPrice($retailList->id, $unitId, 1, 5000, $t1, null, 'Giá ban đầu');
        $directory->setPrice($retailList->id, $unitId, 1, 5500, $t2, null, 'Điều chỉnh tăng giá');

        $atT1 = $resolver->resolve(new PriceQuery($unitId, 1, at: $t1->addHour()));
        $atT2 = $resolver->resolve(new PriceQuery($unitId, 1, at: $t2->addHour()));

        $this->assertTrue($atT1->found);
        $this->assertSame(5000, $atT1->unitPrice?->amount());

        $this->assertTrue($atT2->found);
        $this->assertSame(5500, $atT2->unitPrice?->amount());

        // Both historical rows remain in history
        $history = $directory->listHistoryForUnit($retailList->id, $unitId);
        $this->assertCount(2, $history);
    }
}
