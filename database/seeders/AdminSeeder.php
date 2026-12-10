<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Admin\Models\Admin;
use App\Modules\Role\Models\Role;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Admin::query()->firstOrCreate(
            ['email' => 'admin@taphoa.local'],
            [
                'name' => 'Quản trị viên',
                'phone' => '0900000001',
                'password' => 'Admin@123456',
                'is_super_admin' => true,
                'status' => AdminStatus::ACTIVE,
            ],
        );

        $superAdminRole = Role::query()->where('code', Role::CODE_SUPER_ADMIN)->first();
        if ($superAdminRole !== null) {
            DB::table('admin_roles')->insertOrIgnore([
                'admin_id' => $admin->id,
                'role_id' => $superAdminRole->id,
                'created_at' => app(BusinessTime::class)->now(),
            ]);
        }
    }
}
