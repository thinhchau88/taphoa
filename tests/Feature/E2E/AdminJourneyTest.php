<?php

declare(strict_types=1);

namespace Tests\Feature\E2E;

use App\Modules\Order\Models\Order;
use App\Modules\Payment\Contracts\BankTransferInstructions;
use Illuminate\Support\Facades\DB;

/**
 * Back-office journey: login → catalogue set-up → stock receipt → customer buys → fulfilment →
 * payment → reports/CSV, all through the real admin routes.
 */
class AdminJourneyTest extends E2ETestCase
{
    public function test_admin_login_logout_and_wrong_password(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.login'))->assertOk();

        $this->from(route('admin.login'))->post(route('admin.login.store'), [
            'identifier' => 'admin@taphoa.local', 'password' => 'sai-mat-khau',
        ])->assertSessionHasErrors();
        $this->assertGuest('admin');

        // A customer session must not open the admin area.
        $this->registerCustomer('Khách', '0900111222', null);
        $this->post(route('login.store'), ['identifier' => '0900111222', 'password' => 'Secret123!']);
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->post(route('logout'));

        $this->loginAdmin($this->seedAdmin());
        $this->get(route('admin.dashboard'))->assertOk();

        // An admin session must not open the customer account.
        $this->get(route('account.index'))->assertRedirect(route('login'));

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }

    public function test_full_trade_cycle_from_catalogue_setup_to_report_export(): void
    {
        $admin = $this->seedAdmin();
        $this->loginAdmin($admin);

        // --- Catalogue set-up through the admin forms ------------------------------------------
        $this->post(route('admin.categories.store'), ['name' => 'Đồ khô E2E', 'is_active' => 1])->assertRedirect();
        $categoryId = (int) DB::table('categories')->where('name', 'Đồ khô E2E')->value('id');
        $this->assertGreaterThan(0, $categoryId);

        $this->post(route('admin.suppliers.store'), ['name' => 'NCC Hạt Việt', 'phone' => '0909555666'])->assertRedirect();
        $supplierId = (int) DB::table('suppliers')->where('name', 'NCC Hạt Việt')->value('id');
        $this->assertGreaterThan(0, $supplierId);

        $this->from(route('admin.products.create'))->post(route('admin.products.store'), ['name' => ''])
            ->assertSessionHasErrors(['name', 'category_id']);

        $this->post(route('admin.products.store'), [
            'name' => 'Hạt điều rang muối 500g',
            'category_id' => $categoryId,
            'product_type' => 'SIMPLE',
            'sku' => 'HAT-DIEU-500',
            'barcode' => '8930001112223',
            'status' => 'ACTIVE',
            'track_expiry' => 1,
        ])->assertRedirect();

        $variantId = (int) DB::table('product_variants')->where('sku', 'HAT-DIEU-500')->value('id');
        $unitId = (int) DB::table('product_variant_units')->where('product_variant_id', $variantId)->value('id');
        $slug = (string) DB::table('products')->where('name', 'Hạt điều rang muối 500g')->value('slug');
        $this->assertGreaterThan(0, $unitId);

        // Not visible to buyers without a price/stock yet is fine; price it now.
        $retailListId = (int) DB::table('price_lists')->where('code', 'RETAIL')->value('id');
        $this->post(route('admin.price-lists.items.store', $retailListId), [
            'product_variant_unit_id' => $unitId, 'min_quantity' => 1, 'price' => 120000, 'change_reason' => 'Giá mở bán',
        ])->assertRedirect();
        $this->assertSame(
            '120000.00',
            (string) DB::table('price_list_items')->where('product_variant_unit_id', $unitId)->where('min_quantity', 1)->value('price'),
        );

        // --- Receive stock ------------------------------------------------------------------------
        $this->post(route('admin.goods-receipts.store'), [
            'supplier_id' => $supplierId,
            'items' => [['variant_unit_id' => $unitId, 'quantity' => 24, 'unit_cost' => 90000, 'batch_code' => 'HD-001', 'expires_on' => now()->addMonths(6)->toDateString()]],
        ])->assertRedirect(route('admin.goods-receipts.index'));
        $this->assertSame(24, $this->stock($unitId));
        $this->assertSame(
            24,
            (int) DB::table('inventory_batch_balances')->where('product_variant_unit_id', $unitId)->sum('on_hand_quantity'),
        );
        $this->get(route('admin.inventory.index'))->assertOk()->assertSee('Hạt điều rang muối 500g');
        $this->get(route('admin.goods-receipts.index'))->assertOk();

        // Receiving needs at least one item
        $this->post(route('admin.goods-receipts.store'), ['items' => []])->assertSessionHasErrors('items');

        // The storefront now sells it
        $this->post(route('admin.logout'));
        $this->get(route('products.show', $slug))->assertOk()->assertSee('120.000');

        // --- A customer buys 3 (COD) and another 2 ------------------------------------------------
        $buyer = $this->registerCustomer('Ngô Bảo Châu', '0966777888', 'chau@example.com');
        $this->post(route('login.store'), ['identifier' => '0966777888', 'password' => 'Secret123!']);
        $this->post(route('cart.items.add'), ['variant_unit_id' => $unitId, 'quantity' => 3]);
        $this->post(route('checkout.place'), $this->deliveryForm('COD'))->assertRedirect();
        $this->post(route('cart.items.add'), ['variant_unit_id' => $unitId, 'quantity' => 2]);
        $this->post(route('checkout.place'), $this->deliveryForm('COD'))->assertRedirect();
        $this->post(route('logout'));

        $orders = Order::query()->where('customer_id', $buyer->id)->orderBy('id')->get();
        $this->assertCount(2, $orders);
        [$main, $cancelled] = [$orders[0], $orders[1]];
        $this->assertEquals(360000, $main->grand_total);
        $this->assertEquals(240000, $cancelled->grand_total);
        $this->assertSame(19, $this->stock($unitId));

        // --- Fulfilment ---------------------------------------------------------------------------
        $this->loginAdmin($admin);
        $this->get(route('admin.orders.index'))->assertOk()->assertSee($main->code)->assertSee($cancelled->code);
        $this->get(route('admin.orders.index', ['status' => 'PENDING', 'q' => $main->code]))->assertOk()->assertSee($main->code);
        $this->get(route('admin.orders.show', $main->id))->assertOk()->assertSee('Hạt điều rang muối 500g');

        $this->post(route('admin.orders.transition', $main->id), ['to_status' => 'CONFIRMED'])->assertSessionHasNoErrors();
        $this->assertSame('CONFIRMED', Order::query()->findOrFail($main->id)->status->value);

        // Going backwards is refused and nothing moves
        $this->post(route('admin.orders.transition', $main->id), ['to_status' => 'PENDING'])->assertSessionHas('error');
        $this->assertSame('CONFIRMED', Order::query()->findOrFail($main->id)->status->value);

        $this->post(route('admin.orders.transition', $main->id), ['to_status' => 'SHIPPING'])->assertSessionHasNoErrors();
        $shipping = Order::query()->findOrFail($main->id);
        $this->assertSame('ISSUED', $shipping->inventory_status->value);
        $this->assertEquals(270000, $shipping->cost_total, 'COGS = 3 x batch cost 90,000');
        $this->assertSame(
            21,
            (int) DB::table('inventory_batch_balances')->where('product_variant_unit_id', $unitId)->sum('on_hand_quantity'),
        );

        $this->post(route('admin.orders.transition', $main->id), ['to_status' => 'COMPLETED'])->assertSessionHasNoErrors();
        $done = Order::query()->findOrFail($main->id);
        $this->assertSame('COMPLETED', $done->status->value);
        $this->assertSame('UNPAID', $done->payment_status->value, 'COD cash is collected separately');

        // A completed order is terminal: cannot be re-opened or cancelled through the transition route
        $this->post(route('admin.orders.transition', $main->id), ['to_status' => 'CANCELLED'])->assertSessionHas('error');
        $this->assertSame('COMPLETED', Order::query()->findOrFail($main->id)->status->value);

        // Record cash on delivery: partial then remainder; overpay is rejected
        $this->post(route('admin.orders.payments.record', $main->id), ['method_code' => 'CASH', 'amount' => 100000])
            ->assertSessionHasNoErrors();
        $this->assertSame('PARTIALLY_PAID', Order::query()->findOrFail($main->id)->payment_status->value);
        $this->post(route('admin.orders.payments.record', $main->id), ['method_code' => 'CASH', 'amount' => 999999999]);
        $this->assertEquals(100000, Order::query()->findOrFail($main->id)->paid_amount, 'overpayment must not be recorded');
        $this->post(route('admin.orders.payments.record', $main->id), ['method_code' => 'CASH', 'amount' => 260000])
            ->assertSessionHasNoErrors();
        $paid = Order::query()->findOrFail($main->id);
        $this->assertSame('PAID', $paid->payment_status->value);
        $this->assertEquals(360000, $paid->paid_amount);
        $this->assertSame(2, DB::table('payments')->where('order_id', $main->id)->where('status', 'SUCCEEDED')->count());

        // Cancel the second order from the admin panel → reservation released
        $this->post(route('admin.orders.cancel', $cancelled->id), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.orders.cancel', $cancelled->id), ['reason' => 'Khách hẹn lại'])->assertRedirect();
        $c = Order::query()->findOrFail($cancelled->id);
        $this->assertSame('CANCELLED', $c->status->value);
        $this->assertSame('RELEASED', $c->inventory_status->value);
        $this->assertSame(21, $this->stock($unitId));

        // Customers / payments / inventory pages reflect the activity
        $this->get(route('admin.customers.index'))->assertOk()->assertSee('Ngô Bảo Châu');
        $this->get(route('admin.customers.show', $buyer->id))->assertOk()->assertSee('0966777888');
        $this->get(route('admin.payments.index'))->assertOk();
        $this->get(route('admin.inventory.transactions'))->assertOk();

        // --- Reports + CSV ------------------------------------------------------------------------
        $this->get(route('admin.reports.index'))->assertOk();
        $this->get(route('admin.reports.show', 'revenue'))->assertOk();
        $this->get(route('admin.reports.show', 'does-not-exist'))->assertNotFound();

        $csv = $this->get(route('admin.reports.export', 'gross-profit'))->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $body = $csv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body, 'UTF-8 BOM for Excel');
        $this->assertGreaterThanOrEqual(2, count(array_filter(explode("\n", trim($body)))), 'header + at least one data row');
        // Daily summary: only the completed order counts (revenue 360,000, COGS 270,000, profit 90,000)
        $this->assertStringContainsString(',1,360000,270000,90000,', $body);
    }

    public function test_credit_repayment_from_admin_settles_debt_oldest_first(): void
    {
        $p = $this->makeProduct('Đường tinh luyện 1kg', 25000, 50, 18000);
        $admin = $this->seedAdmin();
        $customer = $this->registerCustomer('Tiệm tạp hóa Bà Sáu', '0955111222', null);
        $this->enableCredit($customer);

        // Two credit sales over POS
        $this->loginAdmin($admin);
        foreach ([[4, 100000], [2, 0]] as [$qty, $cash]) {
            $this->postJson(route('pos.cart.customer'), ['customer_id' => $customer->id])->assertOk();
            $this->postJson(route('pos.cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => $qty])->assertOk();
            $payments = $cash > 0 ? [['method_code' => 'CASH', 'amount' => 40000], ['method_code' => 'CREDIT', 'amount' => 60000]] : [['method_code' => 'CREDIT', 'amount' => 50000]];
            $this->postJson(route('pos.checkout'), ['payments' => $payments])->assertOk();
        }
        // 60,000 + 50,000 outstanding
        $balance = fn () => (string) DB::table('customer_credit_accounts')->where('customer_id', $customer->id)->value('balance');
        $this->assertSame('110000.00', $balance());

        $this->get(route('admin.credit.index'))->assertOk()->assertSee('Tiệm tạp hóa Bà Sáu');
        $this->get(route('admin.credit.show', $customer->id))->assertOk();

        // Repayment validation
        $this->post(route('admin.credit.repayment', $customer->id), ['method_code' => 'CASH', 'amount' => 0])->assertSessionHasErrors('amount');

        // Pay 70,000 → first debt (60,000) settled, 10,000 on the second
        $this->post(route('admin.credit.repayment', $customer->id), ['method_code' => 'BANK_TRANSFER', 'amount' => 70000, 'reference_no' => 'TT-01'])
            ->assertSessionHasNoErrors();
        $this->assertSame('40000.00', $balance());

        $debts = DB::table('customer_debts')->where('customer_id', $customer->id)->orderBy('id')->get();
        $this->assertSame('SETTLED', $debts[0]->status);
        $this->assertSame('10000.00', (string) $debts[1]->settled_amount);

        $orders = Order::query()->where('customer_id', $customer->id)->orderBy('id')->get();
        $this->assertSame('PAID', $orders[0]->payment_status->value);
        $this->assertSame('SETTLED', $orders[0]->debt_status->value);
        $this->assertSame('OUTSTANDING', $orders[1]->debt_status->value);

        // Repayment is recorded as a debt repayment, not as order revenue
        $this->assertSame(1, DB::table('payments')->where('purpose', 'DEBT_REPAYMENT')->count());

        // Over-paying more than owed is refused
        $this->post(route('admin.credit.repayment', $customer->id), ['method_code' => 'CASH', 'amount' => 500000]);
        $this->assertSame('40000.00', $balance());

        // Pay the rest
        $this->post(route('admin.credit.repayment', $customer->id), ['method_code' => 'CASH', 'amount' => 40000])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $balance());
        $this->assertSame(0, DB::table('customer_debts')->where('customer_id', $customer->id)->where('status', '!=', 'SETTLED')->count());
    }

    public function test_bank_transfer_confirmation_flow_from_admin(): void
    {
        $this->configureBank();
        $p = $this->makeProduct('Cà phê G7 hộp', 60000, 15, 42000);
        $customer = $this->registerCustomer('Mai Anh', '0977123123', null);

        $this->post(route('login.store'), ['identifier' => '0977123123', 'password' => 'Secret123!']);
        $this->post(route('cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => 2]);
        $this->post(route('checkout.place'), $this->deliveryForm('BANK_TRANSFER'))->assertRedirect();
        $this->post(route('logout'));
        $order = Order::query()->where('customer_id', $customer->id)->sole();

        $this->loginAdmin($this->seedAdmin());

        // Operator records the statement line, then confirms it against the order
        $reference = app(BankTransferInstructions::class)->referenceFor($order->code);
        $this->post(route('admin.bank-transactions.store'), [
            'amount' => 120000,
            'transferred_at' => now('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i'),
            'content' => 'CK '.$reference.' Mai Anh',
            'bank_reference' => 'FT-E2E-1',
            'sender_name' => 'Mai Anh',
        ])->assertSessionHasNoErrors();

        $tx = DB::table('bank_transactions')->first();
        $this->assertNotNull($tx, 'bank transaction stored');

        $this->post(route('admin.bank-transactions.confirm', $tx->id), ['order_code' => $order->code])->assertSessionHasNoErrors();

        $paid = Order::query()->findOrFail($order->id);
        $this->assertSame('PAID', $paid->payment_status->value);
        $this->assertEquals(120000, $paid->paid_amount);
        $this->assertSame('CONFIRMED', DB::table('bank_transactions')->where('id', $tx->id)->value('status'));
    }
}
