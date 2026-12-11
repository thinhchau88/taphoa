<?php

declare(strict_types=1);

namespace Tests\Feature\E2E;

use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Order\Models\Order;
use App\Modules\Role\Models\Role;
use Illuminate\Support\Facades\DB;

/**
 * Counter sales over the real POS routes with a cashier session.
 */
class PosJourneyTest extends E2ETestCase
{
    public function test_cashier_searches_prices_by_group_and_tier_and_sells_walk_in_with_mixed_payment(): void
    {
        $p = $this->makeProduct('Bánh quy bơ Cosy', 100000, 30, 65000, wholesale: 80000, tier: [5, 90000]);
        $cashier = $this->adminWithRole(Role::CODE_CASHIER);

        // Not logged in
        $this->getJson(route('pos.products'))->assertUnauthorized();

        $this->loginAdmin($cashier);
        $this->get(route('pos.index'))->assertOk();

        // Search by name, SKU and barcode
        foreach (['Cosy', $p['sku'], $p['barcode']] as $term) {
            $this->getJson(route('pos.products', ['q' => $term]))->assertOk()
                ->assertJsonPath('data.0.sku', $p['sku'])
                ->assertJsonPath('data.0.availableQuantity', 30);
        }
        $this->getJson(route('pos.products', ['q' => 'khong-co-gi']))->assertOk()->assertJsonCount(0, 'data');

        // Quantity tier: 5+ → 90,000 each
        $this->postJson(route('pos.cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => 2])
            ->assertOk()->assertJsonPath('data.grand_total', '200000.00');
        $this->patchJson(route('pos.cart.items.update', $p['unitId']), ['quantity' => 5])
            ->assertOk()->assertJsonPath('data.grand_total', '450000.00');

        // Selling more than is in stock is refused and the cart stays valid
        $this->patchJson(route('pos.cart.items.update', $p['unitId']), ['quantity' => 500])->assertStatus(422);

        // Cashiers have no manual-discount right
        $this->postJson(route('pos.cart.discount'), ['order_discount_amount' => 5000])->assertForbidden();

        // Back to 2 and complete as walk-in with CASH + BANK_TRANSFER
        $this->patchJson(route('pos.cart.items.update', $p['unitId']), ['quantity' => 2])->assertOk();

        // Underpaying a walk-in is refused (no credit for walk-in) and stock is untouched
        $this->postJson(route('pos.checkout'), ['payments' => [['method_code' => 'CASH', 'amount' => 50000]]])->assertStatus(422);
        $this->assertSame(30, $this->stock($p['unitId']));
        $this->assertSame(0, Order::query()->count());

        $res = $this->postJson(route('pos.checkout'), [
            'idempotency_key' => 'e2e-pos-1',
            'payments' => [
                ['method_code' => 'CASH', 'amount' => 120000, 'tendered_amount' => 150000],
                ['method_code' => 'BANK_TRANSFER', 'amount' => 80000, 'reference_no' => 'VCB-E2E'],
            ],
        ])->assertOk();

        $order = Order::query()->findOrFail((int) $res->json('data.order_id'));
        $this->assertSame('COMPLETED', $order->status->value);
        $this->assertSame('PAID', $order->payment_status->value);
        $this->assertSame('ISSUED', $order->inventory_status->value);
        $this->assertSame('NONE', $order->debt_status->value);
        $this->assertEquals(200000, $order->grand_total);
        $this->assertEquals(200000, $order->paid_amount);
        $this->assertEquals(130000, $order->cost_total);
        $this->assertTrue((bool) $order->is_walk_in);
        $this->assertSame(28, $this->stock($p['unitId']));
        $this->assertSame(
            ['BANK_TRANSFER' => '80000.00', 'CASH' => '120000.00'],
            DB::table('payments')->where('order_id', $order->id)->where('status', 'SUCCEEDED')->orderBy('payment_method_code')->pluck('amount', 'payment_method_code')->map(fn ($v) => (string) $v)->all(),
        );

        // Cart is empty after checkout
        $this->getJson(route('pos.cart.show'))->assertOk()->assertJsonPath('data.grand_total', '0.00');

        // Receipt + history
        $this->get(route('pos.orders.receipt', $order->id))->assertOk()
            ->assertSee($order->code)->assertSee('Bánh quy bơ Cosy')->assertSee('200.000');
        $this->get(route('pos.orders.index', ['q' => $order->code]))->assertOk()->assertSee($order->code);
        $this->get(route('pos.orders.show', $order->id))->assertOk();

        // Retried checkout with the same key must not double-sell
        $this->postJson(route('pos.cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => 2]);
        $this->postJson(route('pos.checkout'), [
            'idempotency_key' => 'e2e-pos-1',
            'payments' => [['method_code' => 'CASH', 'amount' => 200000]],
        ]);
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(28, $this->stock($p['unitId']));

        // Cashier cannot cancel (no order.cancel) → stock stays sold
        $this->post(route('pos.orders.cancel', $order->id), ['reason' => 'thử'])->assertForbidden();
        $this->assertSame('COMPLETED', Order::query()->findOrFail($order->id)->status->value);
    }

    public function test_wholesale_customer_gets_group_price_and_manager_cancel_restores_stock(): void
    {
        $p = $this->makeProduct('Nước suối Aquafina thùng', 100000, 20, 70000, wholesale: 80000);
        $manager = $this->adminWithRole(Role::CODE_MANAGER);
        $customer = $this->registerCustomer('Đại lý Sỉ Phát', '0911777888', null);
        $admin = $this->seedAdmin();
        app(CustomerAccountService::class)->changeGroup(
            $customer->id,
            (int) CustomerGroup::query()->where('code', 'WHOLESALE')->value('id'),
            $admin->id,
            $admin->name,
            'Nâng nhóm sỉ',
        );

        $this->loginAdmin($manager);

        $this->getJson(route('pos.customers', ['q' => '0911777888']))->assertOk()->assertJsonFragment(['name' => 'Đại lý Sỉ Phát']);
        $this->postJson(route('pos.cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => 4])
            ->assertOk()->assertJsonPath('data.grand_total', '400000.00');
        $this->postJson(route('pos.cart.customer'), ['customer_id' => $customer->id])
            ->assertOk()->assertJsonPath('data.customer.customerGroupCode', 'WHOLESALE')
            ->assertJsonPath('data.grand_total', '320000.00');

        // Manager may discount
        $this->postJson(route('pos.cart.discount'), ['order_discount_amount' => 20000])->assertOk()
            ->assertJsonPath('data.grand_total', '300000.00');

        $res = $this->postJson(route('pos.checkout'), ['payments' => [['method_code' => 'CASH', 'amount' => 300000]]])->assertOk();
        $order = Order::query()->findOrFail((int) $res->json('data.order_id'));
        $this->assertSame($customer->id, (int) $order->customer_id);
        $this->assertSame('WHOLESALE', $order->customer_group_code);
        $this->assertEquals(300000, $order->grand_total);
        $this->assertEquals(20000, $order->order_discount_amount);
        $this->assertSame(16, $this->stock($p['unitId']));

        // Manager cancels from POS history → stock returns, order cancelled
        $this->post(route('pos.orders.cancel', $order->id), ['reason' => 'Khách trả hàng'])
            ->assertRedirect(route('pos.orders.show', $order->id));
        $cancelled = Order::query()->findOrFail($order->id);
        $this->assertSame('CANCELLED', $cancelled->status->value);
        $this->assertSame('RETURNED', $cancelled->inventory_status->value);
        $this->assertSame(20, $this->stock($p['unitId']));
        $this->assertSame(
            20,
            (int) DB::table('inventory_batch_balances')->where('product_variant_unit_id', $p['unitId'])->sum('on_hand_quantity'),
        );
    }

    public function test_fefo_sells_earliest_expiry_batch_first_and_credit_sale_creates_debt(): void
    {
        // Batch LATE is received first but expires later; batch SOON expires first.
        $p = $this->makeProduct('Sữa chua Vinamilk lốc', 30000, 0);
        $this->receive($p['unitId'], 5, 20000, 'LATE', now()->addMonths(5)->toDateString());
        $this->receive($p['unitId'], 5, 22000, 'SOON', now()->addDays(20)->toDateString());
        $this->assertSame(10, $this->stock($p['unitId']));

        $cashier = $this->adminWithRole(Role::CODE_CASHIER);
        $customer = $this->registerCustomer('Chị Tư bán hàng rong', '0905111000', null);
        $this->enableCredit($customer);

        $this->loginAdmin($cashier);
        $this->postJson(route('pos.cart.customer'), ['customer_id' => $customer->id])->assertOk();
        $this->postJson(route('pos.cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => 7])->assertOk();
        $res = $this->postJson(route('pos.checkout'), [
            'payments' => [['method_code' => 'CASH', 'amount' => 100000], ['method_code' => 'CREDIT', 'amount' => 110000]],
        ])->assertOk();

        $order = Order::query()->findOrFail((int) $res->json('data.order_id'));

        $onHand = fn (string $code) => (int) DB::table('inventory_batch_balances as b')
            ->join('inventory_batches as ib', 'ib.id', '=', 'b.inventory_batch_id')
            ->where('ib.batch_code', $code)->where('b.product_variant_unit_id', $p['unitId'])->value('b.on_hand_quantity');
        $this->assertSame(0, $onHand('SOON'), 'earliest-expiring batch is drained first');
        $this->assertSame(3, $onHand('LATE'));

        // COGS = 5 x 22,000 + 2 x 20,000
        $this->assertEquals(150000, $order->cost_total);
        $this->assertEquals(210000, $order->grand_total);
        $this->assertEquals(100000, $order->paid_amount);
        $this->assertEquals(110000, $order->credit_amount);
        $this->assertSame('PARTIALLY_PAID', $order->payment_status->value);
        $this->assertSame('OUTSTANDING', $order->debt_status->value);
        $this->assertSame('110000.00', (string) DB::table('customer_credit_accounts')->where('customer_id', $customer->id)->value('balance'));
        $this->assertSame(3, $this->stock($p['unitId']));
    }

    public function test_walk_in_customer_cannot_be_given_credit_and_non_credit_customer_is_refused(): void
    {
        $p = $this->makeProduct('Kẹo dẻo Haribo', 20000, 10, 12000);
        $plain = $this->registerCustomer('Khách không nợ', '0905222111', null);
        $this->loginAdmin($this->adminWithRole(Role::CODE_MANAGER));

        $this->postJson(route('pos.cart.customer'), ['customer_id' => $plain->id])->assertOk();
        $this->postJson(route('pos.cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => 2])->assertOk();
        $this->postJson(route('pos.checkout'), ['payments' => [['method_code' => 'CREDIT', 'amount' => 40000]]])->assertStatus(422);

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(10, $this->stock($p['unitId']));
        $this->assertSame(0, DB::table('customer_debts')->count());
    }
}
