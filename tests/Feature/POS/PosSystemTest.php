<?php

declare(strict_types=1);

namespace Tests\Feature\POS;

use App\Modules\Admin\Contracts\AdminManager;
use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Credit\Contracts\CreditLedger;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Inventory\Contracts\GoodsReceiptPort;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Order\Enums\OrderInventoryStatus;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Pricing\Contracts\PriceListDirectory;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Role\Models\Role;
use App\Modules\Supplier\Contracts\SupplierDirectory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosSystemTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    /**
     * @return array{admin: Admin, categoryId: int, unitId: int, retailListId: int, wholesaleListId: int}
     */
    private function seedPosProduct(): array
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        /** @var PriceListDirectory $priceLists */
        $priceLists = app(PriceListDirectory::class);
        /** @var SupplierDirectory $suppliers */
        $suppliers = app(SupplierDirectory::class);
        /** @var GoodsReceiptPort $receipts */
        $receipts = app(GoodsReceiptPort::class);

        $cat = $categories->create(['name' => 'Bánh kẹo POS'], $admin->id, $admin->name);
        $product = $products->createProduct([
            'name' => 'Bánh quy bơ Danisa',
            'category_id' => $cat->id,
            'product_type' => 'SIMPLE',
            'sku' => 'POS-DANISA-01',
            'barcode' => '8931112223334',
            'status' => 'ACTIVE',
        ], $admin->id, $admin->name);

        $unitId = $product->variants[0]->units[0]->id;

        $retailList = PriceList::query()->where('code', 'RETAIL')->sole();
        $wholesaleList = PriceList::query()->where('code', 'WHOLESALE')->sole();

        // Retail: 100,000 (qty >= 1), tier 90,000 (qty >= 5)
        $priceLists->setPrice($retailList->id, $unitId, 1, 100000, reason: 'Giá lẻ', actorAdminId: $admin->id, actorName: $admin->name);
        $this->travel(1)->seconds();
        $priceLists->setPrice($retailList->id, $unitId, 5, 90000, reason: 'Giá lẻ sỉ nhẹ', actorAdminId: $admin->id, actorName: $admin->name);

        // Wholesale: 80,000 (qty >= 1)
        $priceLists->setPrice($wholesaleList->id, $unitId, 1, 80000, reason: 'Giá sỉ', actorAdminId: $admin->id, actorName: $admin->name);

        $supplier = $suppliers->create(['name' => 'NCC POS', 'phone' => '0909888777'], $admin->id, $admin->name);
        $receipts->createAndPostReceipt(
            items: [
                [
                    'variant_unit_id' => $unitId,
                    'quantity' => 30,
                    'unit_cost' => 65000,
                    'batch_code' => 'BATCH-POS-1',
                    'expires_on' => now()->addMonths(8)->toDateString(),
                ],
            ],
            supplierId: $supplier->id,
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );

        return [
            'admin' => $admin,
            'categoryId' => $cat->id,
            'unitId' => $unitId,
            'retailListId' => $retailList->id,
            'wholesaleListId' => $wholesaleList->id,
        ];
    }

    public function test_pos_product_lookup_customer_selection_pricing_tiers_and_cart_calculations(): void
    {
        ['admin' => $admin, 'categoryId' => $categoryId, 'unitId' => $unitId] = $this->seedPosProduct();

        /** @var CustomerAccountService $customerService */
        $customerService = app(CustomerAccountService::class);
        $wholesaleCust = $customerService->register('Cửa hàng sỉ A', '0911222333', null, 'Secret123!');
        $wholesaleGroup = CustomerGroup::query()->where('code', 'WHOLESALE')->sole();
        $customerService->changeGroup($wholesaleCust->id, $wholesaleGroup->id, $admin->id, $admin->name, 'Khách sỉ');

        $this->actingAs($admin, 'admin');

        // 1. Terminal page renders
        $this->get(route('pos.index'))->assertOk()->assertSee('Bánh quy bơ Danisa');

        // 2. Product lookup by name, SKU, barcode & category
        $this->getJson(route('pos.products', ['q' => '8931112223334', 'category_id' => $categoryId]))
            ->assertOk()
            ->assertJsonPath('data.0.sku', 'POS-DANISA-01')
            ->assertJsonPath('data.0.availableQuantity', 30)
            ->assertJsonPath('data.0.unitPrice', '100000.00');

        // 3. Add item to walk-in cart -> RETAIL price 100,000
        $this->postJson(route('pos.cart.items.add'), ['variant_unit_id' => $unitId, 'quantity' => 2])
            ->assertOk()
            ->assertJsonPath('data.grand_total', '200000.00');

        // 4. Update qty to 5 -> RETAIL quantity tier 90,000 * 5 = 450,000
        $this->patchJson(route('pos.cart.items.update', $unitId), ['quantity' => 5])
            ->assertOk()
            ->assertJsonPath('data.grand_total', '450000.00');

        // 5. Switch customer to WHOLESALE -> WHOLESALE price 80,000 * 5 = 400,000
        $this->postJson(route('pos.cart.customer'), ['customer_id' => $wholesaleCust->id])
            ->assertOk()
            ->assertJsonPath('data.customer.customerGroupCode', 'WHOLESALE')
            ->assertJsonPath('data.grand_total', '400000.00');

        // 6. Customer search endpoint returns walk-in + registered customer
        $this->getJson(route('pos.customers', ['q' => '0911222333']))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Cửa hàng sỉ A']);
    }

    public function test_pos_walk_in_cash_split_payment_receipt_and_cancellation(): void
    {
        ['admin' => $admin, 'unitId' => $unitId] = $this->seedPosProduct();
        /** @var StockQuery $stockQuery */
        $stockQuery = app(StockQuery::class);

        $this->actingAs($admin, 'admin');

        $this->postJson(route('pos.cart.items.add'), ['variant_unit_id' => $unitId, 'quantity' => 2])->assertOk();

        // Walk-in on credit (insufficient payment) is forbidden
        $this->postJson(route('pos.checkout'), [
            'payments' => [['method_code' => 'CASH', 'amount' => 100000]],
        ])->assertStatus(422);

        // Split payment: 120,000 CASH + 80,000 BANK_TRANSFER = 200,000
        $checkoutRes = $this->postJson(route('pos.checkout'), [
            'payments' => [
                ['method_code' => 'CASH', 'amount' => 120000, 'tendered_amount' => 150000],
                ['method_code' => 'BANK_TRANSFER', 'amount' => 80000, 'reference_no' => 'VCB-POS-01'],
            ],
            'idempotency_key' => 'pos-ui-split-1',
        ])->assertOk();

        $orderId = (int) $checkoutRes->json('data.order_id');
        $orderCode = (string) $checkoutRes->json('data.order_code');
        $this->assertSame(28, $stockQuery->availability($unitId)->availableQuantity);

        // Receipt generation & reprint
        $this->get(route('pos.orders.receipt', $orderId))
            ->assertOk()
            ->assertSee($orderCode)
            ->assertSee('Bánh quy bơ Danisa')
            ->assertSee('CASH')
            ->assertSee('BANK_TRANSFER')
            ->assertSee('@media print', false);

        // POS order history & filtering
        $this->get(route('pos.orders.index', ['q' => $orderCode]))
            ->assertOk()
            ->assertSee($orderCode);

        // POS cancellation restores inventory
        $this->post(route('pos.orders.cancel', $orderId), ['reason' => 'Khách đổi hàng'])
            ->assertRedirect(route('pos.orders.show', $orderId));

        $this->assertSame(30, $stockQuery->availability($unitId)->availableQuantity);
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => OrderStatus::CANCELLED->value,
            'inventory_status' => OrderInventoryStatus::RETURNED->value,
        ]);
    }

    public function test_pos_credit_checkout_and_discount_authorization(): void
    {
        ['admin' => $admin, 'unitId' => $unitId] = $this->seedPosProduct();

        /** @var CustomerAccountService $customerService */
        $customerService = app(CustomerAccountService::class);
        $customer = $customerService->register('Khách quen B', '0944556677', null, 'Secret123!');
        $customerService->setCreditEnabled($customer->id, true, $admin->id, $admin->name);

        // Create a Cashier who has pos.sell but NOT pos.discount
        /** @var AdminManager $adminManager */
        $adminManager = app(AdminManager::class);
        $cashierRole = Role::query()->where('code', Role::CODE_CASHIER)->sole();
        $cashierData = $adminManager->createManager(
            name: 'Thu ngân 1',
            email: 'cashier1@taphoa.local',
            phone: '0988777666',
            password: 'Cashier123!',
            roleIds: [$cashierRole->id],
            actorAdminId: $admin->id,
            actorName: $admin->name,
        );
        $cashier = Admin::query()->findOrFail($cashierData->id);

        $this->actingAs($cashier, 'admin');

        $this->postJson(route('pos.cart.customer'), ['customer_id' => $customer->id])->assertOk();
        $this->postJson(route('pos.cart.items.add'), ['variant_unit_id' => $unitId, 'quantity' => 3])->assertOk();

        // Cashier without pos.discount is blocked from applying discount
        $this->postJson(route('pos.cart.discount'), ['order_discount_amount' => 10000])
            ->assertStatus(403);

        // Cashier CAN checkout on credit for registered credit-enabled customer
        $res = $this->postJson(route('pos.checkout'), [
            'payments' => [
                ['method_code' => 'CASH', 'amount' => 100000],
                ['method_code' => 'CREDIT', 'amount' => 200000],
            ],
        ])->assertOk();

        $this->assertSame('300000.00', $res->json('data.grand_total'));
        $this->assertSame('100000.00', $res->json('data.paid_amount'));
        $this->assertSame('200000.00', $res->json('data.outstanding_amount'));

        /** @var CreditLedger $credit */
        $credit = app(CreditLedger::class);
        $this->assertSame('200000.00', $credit->findAccountByCustomer($customer->id)?->balance);

        // Walk-in customer lookup reflects Walk-In, while registered customer reflects debt
        /** @var CustomerDirectory $custDir */
        $custDir = app(CustomerDirectory::class);
        $this->assertTrue($custDir->walkIn()->isWalkIn);
    }
}
