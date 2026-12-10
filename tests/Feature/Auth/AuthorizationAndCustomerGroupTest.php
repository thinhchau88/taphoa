<?php

namespace Tests\Feature\Auth;

use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Admin\Models\Admin;
use App\Modules\Customer\Enums\CustomerStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Customer\Models\CustomerGroupHistory;
use App\Modules\Role\Models\Permission;
use App\Modules\Role\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AuthorizationAndCustomerGroupTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_unauthorized_users_are_blocked_from_admin_and_customer_areas(): void
    {
        // Guest accessing admin -> redirected to admin login
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.admins.index'))->assertRedirect(route('admin.login'));

        // Guest accessing customer account -> redirected to customer login
        $this->get(route('account.index'))->assertRedirect(route('login'));

        // Logged-in customer accessing admin -> still redirected to admin login (separate guard)
        $retailGroup = CustomerGroup::query()->where('code', CustomerGroup::CODE_RETAIL)->sole();
        $customer = Customer::query()->create([
            'code' => 'KH-AUTH-01',
            'customer_group_id' => $retailGroup->id,
            'name' => 'Customer A',
            'search_name' => 'customer a',
            'phone' => '0944556677',
            'password' => 'Secret1234',
            'status' => CustomerStatus::ACTIVE,
        ]);

        $this->actingAs($customer, 'customer')
            ->get(route('admin.admins.index'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_role_permissions_enforce_access_and_super_admin_has_full_authority(): void
    {
        $superAdmin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $cashierRole = Role::query()->where('code', Role::CODE_CASHIER)->sole();

        $cashier = Admin::query()->create([
            'name' => 'Thu ngân 1',
            'email' => 'cashier@taphoa.local',
            'password' => 'Cashier123',
            'is_super_admin' => false,
            'status' => AdminStatus::ACTIVE,
        ]);

        DB::table('admin_roles')->insert([
            'admin_id' => $cashier->id,
            'role_id' => $cashierRole->id,
            'created_at' => now(),
        ]);

        // Cashier has pos.sell, orders.view, products.view, customer.view, but NOT admin.view or role.manage or credit.manage
        $this->assertTrue(Gate::forUser($cashier)->allows('products.view'));
        $this->assertTrue(Gate::forUser($cashier)->allows('orders.view'));
        $this->assertFalse(Gate::forUser($cashier)->allows('credit.manage'));
        $this->assertFalse(Gate::forUser($cashier)->allows('admin.view'));

        // Super admin has every permission
        $this->assertTrue(Gate::forUser($superAdmin)->allows('products.view'));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('credit.manage'));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('admin.view'));

        // Cashier receives 403 on admin management and role management
        $this->actingAs($cashier, 'admin')
            ->get(route('admin.admins.index'))
            ->assertForbidden();

        $this->actingAs($cashier, 'admin')
            ->get(route('admin.roles.index'))
            ->assertForbidden();

        // Super admin creates a custom role with reports.view and assigns it
        $reportsPermission = Permission::query()->where('code', 'reports.view')->sole();

        $this->actingAs($superAdmin, 'admin')
            ->post(route('admin.roles.store'), [
                'code' => 'ANALYST',
                'name' => 'Phân tích',
                'description' => 'Xem báo cáo',
                'permissions' => [$reportsPermission->id],
            ])
            ->assertRedirect(route('admin.roles.index'));

        $analystRole = Role::query()->where('code', 'ANALYST')->sole();
        $this->assertTrue($analystRole->permissions->contains('code', 'reports.view'));
    }

    public function test_only_authorized_admin_can_change_customer_group_and_audit_history_is_recorded(): void
    {
        $retailGroup = CustomerGroup::query()->where('code', CustomerGroup::CODE_RETAIL)->sole();
        $wholesaleGroup = CustomerGroup::query()->where('code', CustomerGroup::CODE_WHOLESALE)->sole();

        $customer = Customer::query()->create([
            'code' => 'KH-GRP-01',
            'customer_group_id' => $retailGroup->id,
            'name' => 'Đại lý Bình Minh',
            'search_name' => 'dai ly binh minh',
            'phone' => '0977889900',
            'password' => 'Secret1234',
            'status' => CustomerStatus::ACTIVE,
        ]);

        // Cashier has customer.view only, NOT customer.change_group
        $cashierRole = Role::query()->where('code', Role::CODE_CASHIER)->sole();
        $cashier = Admin::query()->create([
            'name' => 'Thu ngân 2',
            'email' => 'cashier2@taphoa.local',
            'password' => 'Cashier123',
            'is_super_admin' => false,
            'status' => AdminStatus::ACTIVE,
        ]);
        DB::table('admin_roles')->insert([
            'admin_id' => $cashier->id,
            'role_id' => $cashierRole->id,
            'created_at' => now(),
        ]);

        $this->actingAs($cashier, 'admin')
            ->post(route('admin.customers.change-group', $customer->id), [
                'customer_group_id' => $wholesaleGroup->id,
                'reason' => 'Thử nâng cấp trái phép',
            ])
            ->assertForbidden();

        $customer->refresh();
        $this->assertSame($retailGroup->id, $customer->customer_group_id);

        // Super admin (or Manager with customer.change_group) can change the group
        $superAdmin = Admin::query()->where('email', 'admin@taphoa.local')->sole();

        $this->actingAs($superAdmin, 'admin')
            ->post(route('admin.customers.change-group', $customer->id), [
                'customer_group_id' => $wholesaleGroup->id,
                'reason' => 'Khách sỉ đủ điều kiện hợp đồng',
            ])
            ->assertRedirect(route('admin.customers.show', $customer->id));

        $customer->refresh();
        $this->assertSame($wholesaleGroup->id, $customer->customer_group_id);

        $history = CustomerGroupHistory::query()
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($retailGroup->id, $history->from_group_id);
        $this->assertSame($wholesaleGroup->id, $history->to_group_id);
        $this->assertSame($superAdmin->id, $history->changed_by_admin_id);
        $this->assertSame('Khách sỉ đủ điều kiện hợp đồng', $history->reason);
        $this->assertNotNull($history->created_at);

        $this->assertDatabaseHas('audit_logs', [
            'module' => 'Customer',
            'action' => 'customer.group_changed',
            'auditable_id' => $customer->id,
            'actor_id' => $superAdmin->id,
            'reason' => 'Khách sỉ đủ điều kiện hợp đồng',
        ]);
    }
}
