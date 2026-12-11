<?php

declare(strict_types=1);

namespace Tests\Feature\E2E;

use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Role\Models\Role;
use App\Modules\Setting\Contracts\SettingReader;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\PaymentGateway\PaymentGatewayFakes;
use Tests\TestCase;

/**
 * Base class for browser-style end-to-end tests: everything is driven through real HTTP routes with
 * a real session cookie (login POSTs, not actingAs) and assertions read the persisted rows.
 */
abstract class E2ETestCase extends TestCase
{
    use PaymentGatewayFakes;
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    protected const ADMIN_PASSWORD = 'Secret12345';

    private int $categoryId = 0;

    private int $counter = 0;

    protected function seedAdmin(): Admin
    {
        return Admin::query()->where('email', 'admin@taphoa.local')->sole();
    }

    protected function adminWithRole(string $roleCode): Admin
    {
        $admin = Admin::query()->create([
            'name' => 'Nhân viên '.$roleCode,
            'email' => strtolower($roleCode).'@taphoa.local',
            'password' => self::ADMIN_PASSWORD,
            'is_super_admin' => false,
            'status' => AdminStatus::ACTIVE,
        ]);

        DB::table('admin_roles')->insert([
            'admin_id' => $admin->id,
            'role_id' => Role::query()->where('code', $roleCode)->value('id'),
            'created_at' => now(),
        ]);

        return $admin;
    }

    /** Log in through the real admin login form and return the follow-up state. */
    protected function loginAdmin(Admin $admin, ?string $password = null): void
    {
        $password ??= $admin->email === 'admin@taphoa.local' ? 'Admin@123456' : self::ADMIN_PASSWORD;
        $this->post(route('admin.login.store'), ['identifier' => $admin->email, 'password' => $password])
            ->assertRedirect();
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    protected function registerCustomer(string $name, string $phone, ?string $email = null, string $password = 'Secret123!'): Customer
    {
        /** @var CustomerAccountService $service */
        $service = app(CustomerAccountService::class);
        $dto = $service->register($name, $phone, $email, $password);

        return Customer::query()->findOrFail($dto->id);
    }

    protected function enableCredit(Customer $customer): void
    {
        $admin = $this->seedAdmin();
        /** @var CustomerAccountService $service */
        $service = app(CustomerAccountService::class);
        $service->setCreditEnabled($customer->id, true, $admin->id, $admin->name);
    }

    protected function configureBank(): void
    {
        foreach (['bank_name' => 'Vietcombank', 'account_number' => '0123456789', 'account_name' => 'TAP HOA'] as $key => $value) {
            DB::table('settings')->where('group', 'bank')->where('key', $key)->update(['value' => $value]);
        }
        app(SettingReader::class)->flush();
    }

    protected function stock(int $unitId): int
    {
        /** @var StockQuery $query */
        $query = app(StockQuery::class);

        return $query->availability($unitId)->availableQuantity;
    }

    /**
     * Create an active product with a retail price (+ optional wholesale and quantity tier) and stock.
     *
     * @param  array{0: int, 1: int}|null  $tier  [minimum quantity, unit price]
     * @return array{productId: int, variantId: int, unitId: int, slug: string, name: string, sku: string, barcode: string}
     */
    protected function makeProduct(
        string $name,
        int $retail,
        int $qty,
        int $cost = 0,
        ?int $wholesale = null,
        ?array $tier = null,
        ?string $expires = null,
    ): array {
        $admin = $this->seedAdmin();
        $n = ++$this->counter;
        $sku = 'E2E-'.$n.'-'.random_int(100, 999);
        $barcode = '893'.str_pad((string) (1000000 + $n), 10, '0', STR_PAD_LEFT);

        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        if ($this->categoryId === 0) {
            $this->categoryId = $categories->create(['name' => 'Nhóm E2E', 'is_featured' => true], $admin->id, $admin->name)->id;
        }

        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        $product = $products->createProduct([
            'name' => $name,
            'category_id' => $this->categoryId,
            'product_type' => 'SIMPLE',
            'sku' => $sku,
            'barcode' => $barcode,
            'status' => 'ACTIVE',
            'is_featured' => true,
        ], $admin->id, $admin->name);
        $unitId = $product->variants[0]->units[0]->id;

        /** @var PriceListDirectory $prices */
        $prices = app(PriceListDirectory::class);
        $retailList = PriceList::query()->where('code', 'RETAIL')->sole();
        $prices->setPrice($retailList->id, $unitId, 1, $retail, reason: 'E2E', actorAdminId: $admin->id, actorName: $admin->name);
        if ($tier !== null) {
            $this->travel(1)->seconds();
            $prices->setPrice($retailList->id, $unitId, $tier[0], $tier[1], reason: 'E2E tier', actorAdminId: $admin->id, actorName: $admin->name);
        }
        if ($wholesale !== null) {
            $wholesaleList = PriceList::query()->where('code', 'WHOLESALE')->sole();
            $prices->setPrice($wholesaleList->id, $unitId, 1, $wholesale, reason: 'E2E sỉ', actorAdminId: $admin->id, actorName: $admin->name);
        }

        if ($qty > 0) {
            $this->receive($unitId, $qty, $cost, 'B-'.$sku, $expires ?? now()->addMonths(6)->toDateString());
        }

        return [
            'productId' => $product->id,
            'variantId' => $product->variants[0]->id,
            'unitId' => $unitId,
            'slug' => $product->slug,
            'name' => $name,
            'sku' => $sku,
            'barcode' => $barcode,
        ];
    }

    protected function receive(int $unitId, int $qty, int $cost, string $batch, string $expires): void
    {
        $admin = $this->seedAdmin();
        /** @var SupplierDirectory $suppliers */
        $suppliers = app(SupplierDirectory::class);
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);
        $supplier = $suppliers->create(['name' => 'NCC '.$batch, 'phone' => '090'.random_int(1000000, 9999999)], $admin->id, $admin->name);
        $receipts->createAndPostReceipt(
            items: [[
                'variant_unit_id' => $unitId,
                'quantity' => $qty,
                'unit_cost' => $cost,
                'batch_code' => $batch,
                'expires_on' => $expires,
            ]],
            supplierId: $supplier->id,
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );
    }

    /**
     * @param  array<string, string|int>  $extra
     * @return array<string, string|int>
     */
    protected function deliveryForm(string $method, array $extra = []): array
    {
        return array_merge([
            'fulfilment_type' => 'DELIVERY',
            'delivery_recipient_name' => 'Người nhận E2E',
            'delivery_phone' => '0900000000',
            'delivery_address' => '1 Đường Thử Nghiệm, Q1',
            'payment_method_code' => $method,
        ], $extra);
    }
}
