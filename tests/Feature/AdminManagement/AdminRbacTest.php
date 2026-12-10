<?php

declare(strict_types=1);

namespace Tests\Feature\AdminManagement;

use App\Modules\Role\Models\Role;
use PHPUnit\Framework\Attributes\DataProvider;

class AdminRbacTest extends AdminManagementTestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function readRoutes(): array
    {
        return [
            'dashboard' => ['GET', 'admin.dashboard', []],
            'customers' => ['GET', 'admin.customers.index', []],
            'groups' => ['GET', 'admin.customer-groups.index', []],
            'orders' => ['GET', 'admin.orders.index', []],
            'price lists' => ['GET', 'admin.price-lists.index', []],
            'settings' => ['GET', 'admin.settings.index', []],
        ];
    }

    #[DataProvider('readRoutes')]
    public function test_guests_are_redirected_to_admin_login(string $method, string $route): void
    {
        $this->call($method, route($route))->assertRedirect(route('admin.login'));
    }

    public function test_cashier_can_view_customers_and_orders_but_not_pricing_or_settings(): void
    {
        $cashier = $this->cashier();

        $this->actingAs($cashier, 'admin')->get(route('admin.customers.index'))->assertOk();
        $this->actingAs($cashier, 'admin')->get(route('admin.orders.index'))->assertOk();
        $this->actingAs($cashier, 'admin')->get(route('admin.price-lists.index'))->assertForbidden();
        $this->actingAs($cashier, 'admin')->get(route('admin.settings.index'))->assertForbidden();
    }

    public function test_cashier_cannot_use_management_actions(): void
    {
        $cashier = $this->cashier();
        $customer = $this->customer('Nguyễn Văn A', '0900000001');
        $order = $this->order($customer);

        $this->actingAs($cashier, 'admin')->post(route('admin.price-lists.store'), ['code' => 'X', 'name' => 'X'])->assertForbidden();
        $this->actingAs($cashier, 'admin')->put(route('admin.settings.update'), ['settings' => [1 => 'x']])->assertForbidden();
        $this->actingAs($cashier, 'admin')->post(route('admin.customer-groups.store'), [])->assertForbidden();
        $this->actingAs($cashier, 'admin')->post(route('admin.customers.change-group', $customer->id), [])->assertForbidden();
        $this->actingAs($cashier, 'admin')->post(route('admin.customers.toggle-status', $customer->id))->assertForbidden();
        $this->actingAs($cashier, 'admin')->post(route('admin.orders.cancel', $order->id), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($cashier, 'admin')->post(route('admin.orders.transition', $order->id), ['to_status' => 'CONFIRMED'])->assertForbidden();
    }

    public function test_accountant_sees_customers_but_not_pricing_changes(): void
    {
        $accountant = $this->adminWithRole(Role::CODE_ACCOUNTANT);

        $this->actingAs($accountant, 'admin')->get(route('admin.customers.index'))->assertOk();
        $this->actingAs($accountant, 'admin')->get(route('admin.orders.index'))->assertOk();
        $this->actingAs($accountant, 'admin')->post(route('admin.price-lists.store'), ['code' => 'X', 'name' => 'X'])->assertForbidden();
    }

    public function test_manager_can_manage_pricing_but_settings_require_manage_permission(): void
    {
        $manager = $this->adminWithRole(Role::CODE_MANAGER);

        $this->actingAs($manager, 'admin')->get(route('admin.price-lists.index'))->assertOk();
        $this->actingAs($manager, 'admin')->get(route('admin.settings.index'))->assertOk();
        $this->actingAs($manager, 'admin')->put(route('admin.settings.update'), ['settings' => [1 => 'x']])->assertForbidden();
    }

    public function test_super_admin_reaches_every_management_page(): void
    {
        $admin = $this->superAdmin();

        foreach (self::readRoutes() as [, $route]) {
            $this->actingAs($admin, 'admin')->get(route($route))->assertOk();
        }
    }

    public function test_sidebar_hides_entries_the_admin_may_not_use(): void
    {
        $html = $this->actingAs($this->cashier(), 'admin')->get(route('admin.orders.index'))->getContent();

        $this->assertStringNotContainsString(route('admin.settings.index'), (string) $html);
        $this->assertStringContainsString(route('admin.orders.index'), (string) $html);
    }
}
