<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Customer\Enums\CustomerStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerAddress;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Order\Models\Order;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\Feature\AdminManagement\AdminManagementTestCase;

/** Phase 12 §4 regression tests: every fixed finding in docs/security-audit.md has a case here. */
final class SecurityRegressionTest extends AdminManagementTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('order-track:127.0.0.1');
    }

    public function test_security_headers_are_sent_on_storefront_and_admin_pages(): void
    {
        foreach (['/', '/admin/login'] as $url) {
            $this->get($url)
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeaderMissing('Strict-Transport-Security');
        }
    }

    public function test_order_tracking_never_reveals_an_order_from_the_code_alone(): void
    {
        $customer = $this->customer('Lê Thị Nạn Nhân', '0911222333');
        $order = $this->order($customer, ['delivery_phone' => '0911222333', 'delivery_address' => '12 Đường Bí Mật']);

        $this->get(route('orders.track', ['code' => $order->code]))
            ->assertOk()
            ->assertDontSee('12 Đường Bí Mật')
            ->assertSee('Không tìm thấy');

        $this->get(route('orders.track', ['code' => $order->code, 'phone' => '0999000111']))
            ->assertDontSee('12 Đường Bí Mật')
            ->assertSee('Không tìm thấy');

        // Same phone written with the +84 prefix still matches.
        $this->get(route('orders.track', ['code' => $order->code, 'phone' => '+84 911 222 333']))
            ->assertSee('12 Đường Bí Mật');
    }

    public function test_order_tracking_stops_answering_after_repeated_wrong_guesses(): void
    {
        $customer = $this->customer('Phạm Văn Nạn', '0911222444');
        $order = $this->order($customer, ['delivery_phone' => '0911222444', 'delivery_address' => '34 Phố Kín']);

        for ($i = 0; $i < 8; $i++) {
            $this->get(route('orders.track', ['code' => $order->code, 'phone' => '09000000'.$i]));
        }

        // Even the correct phone is refused while the lock-out lasts.
        $this->get(route('orders.track', ['code' => $order->code, 'phone' => '0911222444']))
            ->assertDontSee('34 Phố Kín');
    }

    public function test_customer_cannot_read_or_cancel_another_customers_order(): void
    {
        $owner = $this->customer('Chủ đơn', '0933000111');
        $intruder = $this->customer('Kẻ lạ', '0933000222');
        $order = $this->order($owner);

        $this->actingAs($intruder, 'customer');

        $this->get(route('account.orders.show', $order->id))->assertNotFound();
        $this->post(route('account.orders.cancel', $order->id))->assertNotFound();
        $this->assertSame('PENDING', Order::query()->findOrFail($order->id)->status->value);
    }

    public function test_customer_cannot_delete_or_default_another_customers_address(): void
    {
        $owner = $this->customer('Chủ địa chỉ', '0933000333');
        $intruder = $this->customer('Kẻ lạ 2', '0933000444');
        $address = CustomerAddress::query()->create([
            'customer_id' => $owner->id,
            'recipient_name' => 'Chủ',
            'phone' => '0933000333',
            'address_line' => '1 Phố',
            'is_default' => false,
        ]);

        $this->actingAs($intruder, 'customer');

        $this->delete(route('account.addresses.destroy', $address->id));
        $this->assertDatabaseHas('customer_addresses', ['id' => $address->id]);

        $this->post(route('account.addresses.default', $address->id))->assertNotFound();
        $this->assertFalse((bool) CustomerAddress::query()->findOrFail($address->id)->is_default);
    }

    public function test_registration_ignores_privilege_fields_in_the_request(): void
    {
        $vip = CustomerGroup::query()->where('code', '!=', CustomerGroup::CODE_RETAIL)->firstOrFail();

        $this->post(route('register.store'), [
            'name' => 'Kẻ tấn công',
            'phone' => '0944555666',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'customer_group_id' => $vip->id,
            'status' => 'LOCKED',
            'credit_enabled' => 1,
            'credit_limit' => '999999999',
        ]);

        $customer = Customer::query()->where('phone', '0944555666')->firstOrFail();
        $retail = CustomerGroup::query()->where('code', CustomerGroup::CODE_RETAIL)->value('id');
        $this->assertSame($retail, $customer->customer_group_id);
        $this->assertSame(CustomerStatus::ACTIVE, $customer->status);
        $this->assertEmpty($customer->credit_enabled ?? false);
    }

    public function test_forgot_password_answers_identically_for_unknown_and_known_emails(): void
    {
        $this->customer('Có tài khoản', '0955000111', 'known@example.com');

        $known = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'known@example.com']);
        RateLimiter::clear('x');
        $unknown = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'ghost@example.com']);

        $known->assertSessionHas('status')->assertSessionHasNoErrors();
        $unknown->assertSessionHas('status')->assertSessionHasNoErrors();
        $this->assertSame(session('status'), $unknown->getSession()->get('status'));
    }

    public function test_locked_account_message_is_only_shown_with_the_right_password(): void
    {
        $customer = $this->customer('Bị khóa', '0966000111', 'locked@example.com');
        $customer->forceFill(['status' => CustomerStatus::LOCKED])->save();

        $this->post(route('login.store'), ['identifier' => '0966000111', 'password' => 'WrongPass99'])
            ->assertSessionHasErrors(['identifier' => trans('auth.failed')]);

        $this->post(route('login.store'), ['identifier' => '0966000111', 'password' => 'Secret1234'])
            ->assertSessionHasErrors(['identifier' => 'Tài khoản của bạn đã bị khóa.']);
        $this->assertGuest('customer');
    }

    public function test_disabled_admin_status_is_not_disclosed_without_the_password(): void
    {
        $admin = $this->cashier();
        $admin->forceFill(['status' => AdminStatus::DISABLED])->save();

        $this->post(route('admin.login.store'), ['identifier' => $admin->email, 'password' => 'WrongPass99'])
            ->assertSessionHasErrors(['identifier' => trans('auth.failed')]);
        $this->assertGuest('admin');
    }

    public function test_cashier_cannot_reach_admin_areas_outside_the_role(): void
    {
        $this->actingAs($this->cashier(), 'admin');

        $this->get(route('admin.admins.index'))->assertForbidden();
        $this->get(route('admin.settings.index'))->assertForbidden();
        $this->get(route('admin.reports.export', 'revenue'))->assertForbidden();
    }

    public function test_customer_session_does_not_open_admin_or_pos(): void
    {
        $this->actingAs($this->customer('Khách', '0977000111'), 'customer');

        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->get(route('pos.index'))->assertRedirect(route('admin.login'));
    }

    public function test_every_state_changing_route_outside_webhooks_is_csrf_protected_and_webhooks_have_no_session(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) === []) {
                continue;
            }

            // The framework's signed-URL route for the private local disk is not part of the app surface.
            if ($route->uri() === 'storage/{path}') {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $isWebhook = str_starts_with($route->uri(), 'webhooks/');

            if ($isWebhook) {
                $this->assertNotContains('web', $middleware, $route->uri());
                $this->assertContains('throttle:120,1', $middleware, $route->uri());

                continue;
            }

            $this->assertContains('web', $middleware, $route->uri().' lacks the web (session + CSRF) group');
        }
    }

    public function test_abuse_prone_endpoints_are_rate_limited(): void
    {
        $expect = [
            'login.store', 'register.store', 'password.email', 'password.update',
            'admin.login.store', 'admin.password.email', 'admin.password.update',
            'checkout.place', 'orders.track', 'pos.products', 'pos.customers', 'admin.reports.export',
        ];

        foreach ($expect as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $throttled = collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'throttle:'));
            $this->assertTrue($throttled, "{$name} is not throttled");
        }
    }

    public function test_pos_page_escapes_catalogue_text_before_inserting_it_as_html(): void
    {
        $this->actingAs($this->cashier(), 'admin');

        $html = $this->get(route('pos.index'))->assertOk()->getContent();
        $this->assertStringContainsString('esc(item.productName)', $html);
        $this->assertStringContainsString('esc(item.product_name)', $html);
        $this->assertStringNotContainsString('${item.productName}', $html);
    }

    public function test_unknown_payment_gateway_callback_is_a_plain_404(): void
    {
        $this->postJson('/webhooks/payments/nope/ipn', ['a' => 'b'])->assertNotFound()->assertExactJson(['message' => 'not found']);
    }

    public function test_session_cookie_is_http_only_lax_and_secure_by_default_in_production(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $this->assertStringContainsString("env('APP_ENV') === 'production'", (string) file_get_contents(config_path('session.php')));
    }
}
