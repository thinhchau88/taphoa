<?php

declare(strict_types=1);

namespace Tests\Feature\E2E;

use App\Modules\Role\Models\Role;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Role × main-menu matrix, driven through real login sessions. Expectations are the business intent
 * of each role (see docs/admin-management.md), not a copy of the seeder.
 */
class AdminRbacMatrixTest extends E2ETestCase
{
    /** Every top-level menu page and the roles that may open it. */
    private const PAGES = [
        'admin.dashboard' => ['SUPER_ADMIN', 'MANAGER', 'CASHIER', 'WAREHOUSE', 'ACCOUNTANT'],
        'admin.products.index' => ['SUPER_ADMIN', 'MANAGER', 'CASHIER', 'WAREHOUSE'],
        'admin.products.create' => ['SUPER_ADMIN', 'MANAGER'],
        'admin.categories.index' => ['SUPER_ADMIN', 'MANAGER'],
        'admin.brands.index' => ['SUPER_ADMIN', 'MANAGER'],
        'admin.price-lists.index' => ['SUPER_ADMIN', 'MANAGER'],
        'admin.promotions.index' => ['SUPER_ADMIN', 'MANAGER'],
        'admin.customers.index' => ['SUPER_ADMIN', 'MANAGER', 'CASHIER', 'ACCOUNTANT'],
        'admin.credit.index' => ['SUPER_ADMIN', 'MANAGER', 'ACCOUNTANT'],
        'admin.orders.index' => ['SUPER_ADMIN', 'MANAGER', 'CASHIER', 'ACCOUNTANT'],
        'admin.payments.index' => ['SUPER_ADMIN', 'MANAGER', 'CASHIER', 'ACCOUNTANT'],
        'admin.bank-transactions.index' => ['SUPER_ADMIN', 'MANAGER', 'CASHIER', 'ACCOUNTANT'],
        'admin.inventory.index' => ['SUPER_ADMIN', 'MANAGER', 'WAREHOUSE'],
        'admin.goods-receipts.index' => ['SUPER_ADMIN', 'MANAGER', 'WAREHOUSE'],
        'admin.goods-receipts.create' => ['SUPER_ADMIN', 'MANAGER', 'WAREHOUSE'],
        'admin.stock-adjustments.index' => ['SUPER_ADMIN', 'MANAGER', 'WAREHOUSE'],
        'admin.suppliers.index' => ['SUPER_ADMIN', 'MANAGER', 'WAREHOUSE'],
        'admin.purchase-orders.index' => ['SUPER_ADMIN', 'MANAGER', 'WAREHOUSE'],
        // Warehouse sees the inventory reports only (revenue/profit stay financial-only, asserted below).
        'admin.reports.index' => ['SUPER_ADMIN', 'MANAGER', 'ACCOUNTANT', 'WAREHOUSE'],
        'admin.notifications.index' => ['SUPER_ADMIN', 'MANAGER', 'ACCOUNTANT'],
        'admin.sliders.index' => ['SUPER_ADMIN', 'MANAGER'],
        'admin.settings.index' => ['SUPER_ADMIN', 'MANAGER'],
        'admin.admins.index' => ['SUPER_ADMIN'],
        'admin.roles.index' => ['SUPER_ADMIN'],
        'pos.index' => ['SUPER_ADMIN', 'MANAGER', 'CASHIER'],
        'pos.orders.index' => ['SUPER_ADMIN', 'MANAGER', 'CASHIER'],
    ];

    /** @return array<string, array{string}> */
    public static function roles(): array
    {
        return [
            'super admin' => ['SUPER_ADMIN'],
            'manager' => ['MANAGER'],
            'cashier' => ['CASHIER'],
            'warehouse' => ['WAREHOUSE'],
            'accountant' => ['ACCOUNTANT'],
        ];
    }

    #[DataProvider('roles')]
    public function test_menu_pages_open_only_for_the_roles_that_own_them(string $roleCode): void
    {
        $admin = $roleCode === 'SUPER_ADMIN' ? $this->seedAdmin() : $this->adminWithRole($roleCode);
        $this->loginAdmin($admin);

        $wrong = [];
        foreach (self::PAGES as $route => $allowed) {
            $status = $this->get(route($route))->status();
            $shouldOpen = in_array($roleCode, $allowed, true);
            if ($shouldOpen && $status !== 200) {
                $wrong[] = "$roleCode should open $route but got $status";
            }
            if (! $shouldOpen && $status !== 403) {
                $wrong[] = "$roleCode should be denied $route (403) but got $status";
            }
        }

        $this->assertSame([], $wrong, implode("\n", $wrong));
    }

    public function test_write_actions_are_denied_server_side_even_when_the_url_is_known(): void
    {
        $cashier = $this->adminWithRole(Role::CODE_CASHIER);
        $this->loginAdmin($cashier);
        $this->post(route('admin.products.store'), ['name' => 'x'])->assertForbidden();
        $this->post(route('admin.orders.transition', 1), ['to_status' => 'CONFIRMED'])->assertForbidden();
        $this->post(route('admin.credit.repayment', 1), ['method_code' => 'CASH', 'amount' => 1000])->assertForbidden();
        $this->post(route('admin.goods-receipts.store'), ['items' => []])->assertForbidden();
        $this->post(route('admin.price-lists.items.store', 1), [])->assertForbidden();
        $this->get(route('admin.reports.export', 'revenue'))->assertForbidden();
        $this->post(route('admin.logout'));

        $warehouse = $this->adminWithRole(Role::CODE_WAREHOUSE);
        $this->loginAdmin($warehouse);
        $this->post(route('admin.orders.cancel', 1), ['reason' => 'x'])->assertForbidden();
        $this->get(route('admin.payments.index'))->assertForbidden();
        $this->get(route('admin.reports.show', 'revenue'))->assertForbidden();
        $this->postJson(route('pos.checkout'), [])->assertForbidden();
        $this->post(route('admin.logout'));

        $accountant = $this->adminWithRole(Role::CODE_ACCOUNTANT);
        $this->loginAdmin($accountant);
        $this->get(route('admin.reports.show', 'revenue'))->assertOk();
        $this->get(route('admin.reports.export', 'revenue'))->assertOk();
        $this->post(route('admin.products.store'), ['name' => 'x'])->assertForbidden();
        $this->post(route('admin.credit.adjust', 1), ['amount' => 1, 'reason' => 'x'])->assertForbidden();
    }

    public function test_deactivated_admin_is_locked_out_of_an_existing_session(): void
    {
        $manager = $this->adminWithRole(Role::CODE_MANAGER);
        $this->loginAdmin($manager);
        $this->get(route('admin.orders.index'))->assertOk();

        DB::table('admins')->where('id', $manager->id)->update(['status' => 'DISABLED']);

        // A new request must not reuse the guard's in-memory user (a real browser request boots fresh).
        $this->app['auth']->forgetGuards();
        $this->get(route('admin.orders.index'))->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }
}
