<?php

declare(strict_types=1);

namespace Tests\Feature\AdminManagement;

use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Admin\Models\Admin;
use App\Modules\Customer\Enums\CustomerStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Order\Models\Order;
use App\Modules\Role\Models\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class AdminManagementTestCase extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    private int $seq = 0;

    protected function superAdmin(): Admin
    {
        return Admin::query()->where('email', 'admin@taphoa.local')->sole();
    }

    protected function adminWithRole(string $roleCode): Admin
    {
        $admin = Admin::query()->create([
            'name' => 'Nhân viên '.$roleCode,
            'email' => strtolower($roleCode).'@taphoa.local',
            'password' => 'Secret12345',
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

    protected function cashier(): Admin
    {
        return $this->adminWithRole(Role::CODE_CASHIER);
    }

    protected function customer(string $name, string $phone, ?string $email = null, string $group = CustomerGroup::CODE_RETAIL): Customer
    {
        $this->seq++;

        return Customer::query()->create([
            'code' => 'KH-T'.$this->seq,
            'customer_group_id' => CustomerGroup::query()->where('code', $group)->value('id'),
            'name' => $name,
            'search_name' => mb_strtolower($name),
            'phone' => $phone,
            'email' => $email,
            'password' => 'Secret1234',
            'status' => CustomerStatus::ACTIVE,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function order(Customer $customer, array $overrides = []): Order
    {
        $this->seq++;
        $now = CarbonImmutable::now('UTC');

        return Order::query()->create(array_merge([
            'code' => 'ON-T'.str_pad((string) $this->seq, 5, '0', STR_PAD_LEFT),
            'channel' => 'ONLINE',
            'fulfilment_type' => 'DELIVERY',
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'customer_group_id' => $customer->customer_group_id,
            'customer_group_code' => 'RETAIL',
            'customer_group_name' => 'Khách lẻ',
            'price_list_code' => 'RETAIL',
            'price_list_name' => 'Bảng giá lẻ',
            'status' => 'PENDING',
            'payment_status' => 'UNPAID',
            'inventory_status' => 'NOT_ALLOCATED',
            'debt_status' => 'NONE',
            'payment_method_code' => 'COD',
            'grand_total' => '100000.00',
            'ordered_at' => $now,
        ], $overrides));
    }
}
