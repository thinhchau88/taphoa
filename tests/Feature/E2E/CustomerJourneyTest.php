<?php

declare(strict_types=1);

namespace Tests\Feature\E2E;

use App\Modules\Customer\Models\Customer;
use App\Modules\Order\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Storefront journey as a browser would walk it: real cookies, real login/logout POSTs.
 */
class CustomerJourneyTest extends E2ETestCase
{
    public function test_register_logout_and_login_by_email_and_by_phone(): void
    {
        // Guests are bounced from protected pages.
        $this->get(route('account.index'))->assertRedirect(route('login'));
        $this->get(route('checkout.index'))->assertRedirect(route('login'));

        $this->get(route('register'))->assertOk()->assertSee('Đăng ký');

        // Validation errors are shown and nothing is created.
        $this->from(route('register'))->post(route('register.store'), [
            'name' => '', 'phone' => '', 'password' => '123',
        ])->assertRedirect(route('register'))->assertSessionHasErrors(['name', 'phone', 'password']);
        $this->assertDatabaseMissing('customers', ['phone' => '0987000111']);

        $this->post(route('register.store'), [
            'name' => 'Phạm Thị Lan',
            'phone' => '0987000111',
            'email' => 'lan@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
        ])->assertRedirect(route('account.index'));

        $customer = Customer::query()->where('phone', '0987000111')->sole();
        $this->assertSame('lan@example.com', $customer->email);
        $this->assertNotSame('Secret123!', $customer->getAuthPassword(), 'password must be hashed');
        $this->assertAuthenticatedAs($customer, 'customer');
        $this->get(route('account.index'))->assertOk()->assertSee('Phạm Thị Lan');

        // Logout
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest('customer');
        $this->get(route('account.index'))->assertRedirect(route('login'));

        // Wrong password
        $this->from(route('login'))->post(route('login.store'), ['identifier' => 'lan@example.com', 'password' => 'Wrong-pass1'])
            ->assertSessionHasErrors();
        $this->assertGuest('customer');

        // Login by email
        $this->post(route('login.store'), ['identifier' => 'lan@example.com', 'password' => 'Secret123!'])
            ->assertRedirect(route('account.index'));
        $this->assertAuthenticatedAs($customer, 'customer');
        $this->post(route('logout'));

        // Login by phone
        $this->post(route('login.store'), ['identifier' => '0987000111', 'password' => 'Secret123!'])
            ->assertRedirect(route('account.index'));
        $this->assertAuthenticatedAs($customer, 'customer');

        // Already logged-in users cannot reach the login form
        $this->get(route('login'))->assertRedirect();
    }

    public function test_browse_search_filter_detail_empty_states_and_404(): void
    {
        $milk = $this->makeProduct('Sữa chua nha đam E2E', 12000, 40, wholesale: 9000);
        $oil = $this->makeProduct('Dầu ăn Neptune E2E', 55000, 10);

        $this->get(route('home'))->assertOk()->assertSee('Sữa chua nha đam E2E');

        $this->get(route('products.index'))->assertOk()
            ->assertSee('Sữa chua nha đam E2E')->assertSee('Dầu ăn Neptune E2E');

        // Search narrows the list
        $this->get(route('products.index', ['q' => 'Neptune']))->assertOk()
            ->assertSee('Dầu ăn Neptune E2E')->assertDontSee('Sữa chua nha đam E2E');

        // Price filter narrows the list, sort works
        $this->get(route('products.index', ['price_min' => 50000, 'price_max' => 60000]))->assertOk()
            ->assertSee('Dầu ăn Neptune E2E')->assertDontSee('Sữa chua nha đam E2E');

        // No result → empty state
        $this->get(route('products.index', ['q' => 'khong-co-san-pham-nay']))->assertOk()
            ->assertSee('Không tìm thấy sản phẩm phù hợp');

        // Detail: retail price visible to guest, wholesale hidden
        $this->get(route('products.show', $milk['slug']))->assertOk()
            ->assertSee('12.000')->assertDontSee('9.000');

        // Unknown slug → 404
        $this->get(route('products.show', 'khong-ton-tai'))->assertNotFound();
        $this->get('/duong-dan-khong-ton-tai')->assertNotFound();

        // Empty cart
        $this->get(route('cart.index'))->assertOk()->assertSee('Giỏ hàng đang trống');

        // Product detail stays open for an out-of-stock product but cannot be added past stock
        $this->post(route('cart.items.add'), ['variant_unit_id' => $oil['unitId'], 'quantity' => 999])
            ->assertSessionHas('error');
        $this->assertSame(10, $this->stock($oil['unitId']));
    }

    public function test_guest_cart_merges_on_login_and_cod_checkout_reserves_stock_and_can_be_tracked_and_cancelled(): void
    {
        $p = $this->makeProduct('Gạo ST25 túi 5kg', 150000, 20, 110000);
        $customer = $this->registerCustomer('Võ Văn Nam', '0911000222', 'nam@example.com');

        // Guest builds a session cart
        $this->post(route('cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => 2])->assertRedirect(route('cart.index'));
        $this->get(route('cart.index'))->assertOk()->assertSee('300.000');
        $this->assertDatabaseMissing('carts', ['customer_id' => $customer->id]);
        // Header badge shows the real quantity (was hard-coded to 0)
        $this->get(route('cart.index'))->assertSee('data-cart-count>2</span>', false);

        // Login merges it
        $this->post(route('login.store'), ['identifier' => 'nam@example.com', 'password' => 'Secret123!'])
            ->assertRedirect(route('account.index'));
        $this->get(route('cart.index'))->assertOk()->assertSee('300.000')->assertSee('data-cart-count>2</span>', false);

        // Checkout: validation first (missing address for delivery)
        $this->from(route('checkout.index'))->post(route('checkout.place'), ['fulfilment_type' => 'DELIVERY', 'payment_method_code' => 'COD'])
            ->assertSessionHasErrors(['delivery_address']);
        $this->assertSame(0, Order::query()->count());

        $this->get(route('checkout.index'))->assertOk()->assertSee('Gạo ST25 túi 5kg');

        $this->post(route('checkout.place'), $this->deliveryForm('COD', ['idempotency_key' => 'e2e-cod-1']))
            ->assertRedirect();

        $order = Order::query()->where('customer_id', $customer->id)->sole();
        $this->assertSame('PENDING', $order->status->value);
        $this->assertSame('UNPAID', $order->payment_status->value);
        $this->assertSame('RESERVED', $order->inventory_status->value);
        $this->assertSame('COD', $order->payment_method_code);
        $this->assertEquals(300000, $order->grand_total);
        $this->assertSame(18, $this->stock($p['unitId']), 'stock is reserved at placement');
        $this->assertSame(
            2,
            (int) DB::table('inventory_batch_balances')->where('product_variant_id', $p['variantId'])->sum('reserved_quantity'),
        );

        // Cart is emptied afterwards
        $this->get(route('cart.index'))->assertOk()->assertSee('Giỏ hàng đang trống');

        // Double submit with the same idempotency key does not create a second order
        $this->post(route('cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => 2]);
        $this->post(route('checkout.place'), $this->deliveryForm('COD', ['idempotency_key' => 'e2e-cod-1']));
        $this->assertSame(1, Order::query()->where('customer_id', $customer->id)->count());
        $this->post(route('cart.clear'));

        // Tracking: needs matching phone
        $this->post(route('logout'));
        $this->get(route('orders.track', ['code' => $order->code, 'phone' => '0911000222']))
            ->assertOk()->assertSee($order->code)->assertSee('Chờ xác nhận');
        $this->get(route('orders.track', ['code' => $order->code, 'phone' => '0999999999']))
            ->assertOk()->assertSee('Không tìm thấy đơn hàng')->assertDontSee('Gạo ST25');

        // Account history + cancellation of PENDING
        $this->post(route('login.store'), ['identifier' => '0911000222', 'password' => 'Secret123!']);
        $this->get(route('account.orders.index'))->assertOk()->assertSee($order->code);
        $this->get(route('account.orders.show', $order->id))->assertOk()->assertSee('Gạo ST25 túi 5kg');

        // Another customer cannot open this order
        $this->post(route('logout'));
        $other = $this->registerCustomer('Người Lạ', '0911000333', null);
        $this->post(route('login.store'), ['identifier' => '0911000333', 'password' => 'Secret123!']);
        $this->get(route('account.orders.show', $order->id))->assertNotFound();
        $this->post(route('account.orders.cancel', $order->id), ['reason' => 'phá'])->assertNotFound();
        $this->assertSame('PENDING', Order::query()->findOrFail($order->id)->status->value);
        $this->assertNotSame($other->id, $order->customer_id);
        $this->post(route('logout'));

        $this->post(route('login.store'), ['identifier' => '0911000222', 'password' => 'Secret123!']);
        $this->post(route('account.orders.cancel', $order->id), ['reason' => 'Đổi ý'])
            ->assertRedirect(route('account.orders.show', $order->id));

        $fresh = Order::query()->findOrFail($order->id);
        $this->assertSame('CANCELLED', $fresh->status->value);
        $this->assertSame('RELEASED', $fresh->inventory_status->value);
        $this->assertSame(20, $this->stock($p['unitId']), 'reservation released');
        $this->assertSame(
            0,
            (int) DB::table('inventory_batch_balances')->where('product_variant_id', $p['variantId'])->sum('reserved_quantity'),
        );

        // A cancelled order cannot be cancelled again
        $this->post(route('account.orders.cancel', $order->id), ['reason' => 'lần 2'])->assertSessionHas('error');
        $this->assertSame(20, $this->stock($p['unitId']));
    }

    public function test_bank_transfer_checkout_shows_reference_and_is_not_paid_until_confirmed(): void
    {
        $p = $this->makeProduct('Mì Hảo Hảo thùng', 110000, 30, 90000);
        $customer = $this->registerCustomer('Đỗ Thu Hà', '0922111000', null);
        $this->configureBank();

        $this->post(route('login.store'), ['identifier' => '0922111000', 'password' => 'Secret123!']);
        $this->post(route('cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => 3]);
        $this->post(route('checkout.place'), $this->deliveryForm('BANK_TRANSFER'))->assertRedirect();

        $order = Order::query()->where('customer_id', $customer->id)->sole();
        $this->assertEquals(330000, $order->grand_total);
        $this->assertSame('UNPAID', $order->payment_status->value);
        $this->assertSame('BANK_TRANSFER', $order->payment_method_code);
        $this->assertSame(27, $this->stock($p['unitId']));

        $this->get(route('account.orders.show', $order->id))->assertOk()->assertSee($order->code)
            ->assertSee('Vietcombank')->assertSee('0123456789');
        $this->assertDatabaseMissing('payments', ['order_id' => $order->id, 'status' => 'SUCCEEDED']);
    }

    public function test_credit_checkout_only_for_credit_enabled_customers_and_debt_posts_on_completion(): void
    {
        $p = $this->makeProduct('Nước mắm Nam Ngư', 40000, 20, 28000);
        $plain = $this->registerCustomer('Khách thường', '0933000111', null);
        $vip = $this->registerCustomer('Khách công nợ', '0933000222', null);
        $this->enableCredit($vip);

        // A customer without credit is refused
        $this->post(route('login.store'), ['identifier' => '0933000111', 'password' => 'Secret123!']);
        $this->post(route('cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => 1]);
        $this->post(route('checkout.place'), $this->deliveryForm('CREDIT'))->assertSessionHas('error');
        $this->assertSame(0, Order::query()->where('customer_id', $plain->id)->count());
        $this->assertSame(20, $this->stock($p['unitId']));
        $this->post(route('logout'));

        // Credit customer orders 5 x 40,000
        $this->post(route('login.store'), ['identifier' => '0933000222', 'password' => 'Secret123!']);
        $this->post(route('cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => 5]);
        $this->post(route('checkout.place'), $this->deliveryForm('CREDIT'))->assertRedirect();
        $order = Order::query()->where('customer_id', $vip->id)->sole();
        $this->assertEquals(200000, $order->grand_total);
        $this->assertSame('PENDING', $order->status->value);
        $this->assertSame(15, $this->stock($p['unitId']));
        $this->post(route('logout'));

        // Debt does not exist yet (online credit posts on completion)
        $this->assertSame(0, DB::table('customer_debts')->where('customer_id', $vip->id)->count());

        $admin = $this->seedAdmin();
        $this->loginAdmin($admin);
        foreach (['CONFIRMED', 'SHIPPING', 'COMPLETED'] as $to) {
            $this->post(route('admin.orders.transition', $order->id), ['to_status' => $to])->assertSessionHasNoErrors();
        }

        $order->refresh();
        $this->assertSame('COMPLETED', $order->status->value);
        $this->assertSame('ISSUED', $order->inventory_status->value);
        $this->assertSame('OUTSTANDING', $order->debt_status->value);
        $this->assertEquals(200000, DB::table('customer_credit_accounts')->where('customer_id', $vip->id)->value('balance'));
        $this->assertSame(1, DB::table('customer_debts')->where('customer_id', $vip->id)->count());
    }

    public function test_momo_checkout_creates_pending_payment_and_signed_ipn_marks_it_paid(): void
    {
        $this->configureMomo();
        $this->fakeMomoCreate();
        $p = $this->makeProduct('Bia Tiger thùng', 380000, 10, 320000);
        $customer = $this->registerCustomer('Lý Minh Tuấn', '0944000111', null);

        $this->post(route('login.store'), ['identifier' => '0944000111', 'password' => 'Secret123!']);
        $this->post(route('cart.items.add'), ['variant_unit_id' => $p['unitId'], 'quantity' => 1]);
        $this->post(route('checkout.place'), $this->deliveryForm('MOMO'))->assertRedirect();

        $order = Order::query()->where('customer_id', $customer->id)->sole();
        $this->assertSame('UNPAID', $order->payment_status->value);
        $merchantRef = (string) DB::table('payment_gateway_transactions')->value('merchant_ref');
        $this->assertNotSame('', $merchantRef);
        $this->assertSame(
            'PENDING',
            DB::table('payments')->where('order_id', $order->id)->value('status'),
        );

        // Forged IPN is rejected and changes nothing
        $this->postJson(route('webhook.payments.ipn', 'momo'), $this->momoIpn($merchantRef, 380000, 0, [], 'wrong'))
            ->assertStatus(400);
        $this->assertSame('UNPAID', Order::query()->findOrFail($order->id)->payment_status->value);

        // Wrong amount is rejected
        $this->postJson(route('webhook.payments.ipn', 'momo'), $this->momoIpn($merchantRef, 1000))
            ->assertStatus(400);
        $this->assertSame('UNPAID', Order::query()->findOrFail($order->id)->payment_status->value);

        // Genuine IPN → paid, and a replay does not double-pay
        $payload = $this->momoIpn($merchantRef, 380000);
        $this->postJson(route('webhook.payments.ipn', 'momo'), $payload)->assertNoContent();
        $this->postJson(route('webhook.payments.ipn', 'momo'), $payload)->assertNoContent();

        $paid = Order::query()->findOrFail($order->id);
        $this->assertSame('PAID', $paid->payment_status->value);
        $this->assertEquals(380000, $paid->paid_amount);
        $this->assertSame(
            1,
            DB::table('payments')->where('order_id', $order->id)->where('status', 'SUCCEEDED')->count(),
        );
    }
}
