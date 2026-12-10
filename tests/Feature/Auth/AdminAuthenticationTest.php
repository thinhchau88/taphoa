<?php

namespace Tests\Feature\Auth;

use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Admin\Models\Admin;
use App\Modules\Role\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_super_admin_can_login_with_email_or_phone_and_logout(): void
    {
        $superAdmin = Admin::query()->where('email', 'admin@taphoa.local')->sole();

        $this->post(route('admin.login.store'), [
            'identifier' => 'admin@taphoa.local',
            'password' => 'Admin@123456',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($superAdmin, 'admin');
        $this->assertGuest('customer');

        $superAdmin->refresh();
        $this->assertNotNull($superAdmin->last_login_at);
        $this->assertNotNull($superAdmin->last_login_ip);

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');

        // Login via phone
        $this->post(route('admin.login.store'), [
            'identifier' => '0900000001',
            'password' => 'Admin@123456',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($superAdmin, 'admin');
    }

    public function test_super_admin_can_create_manager_assign_roles_and_toggle_status(): void
    {
        $superAdmin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $managerRole = Role::query()->where('code', Role::CODE_MANAGER)->sole();

        $this->actingAs($superAdmin, 'admin')
            ->post(route('admin.admins.store'), [
                'name' => 'Quản lý Mới',
                'email' => 'manager@taphoa.local',
                'phone' => '0911000222',
                'password' => 'Manager123',
                'password_confirmation' => 'Manager123',
                'roles' => [$managerRole->id],
            ])
            ->assertRedirect(route('admin.admins.index'));

        $manager = Admin::query()->where('email', 'manager@taphoa.local')->sole();
        $this->assertFalse($manager->is_super_admin);
        $this->assertSame(AdminStatus::ACTIVE, $manager->status);

        // Manager can log in
        $this->post(route('admin.logout'));
        $this->post(route('admin.login.store'), [
            'identifier' => 'manager@taphoa.local',
            'password' => 'Manager123',
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($manager, 'admin');

        // Super admin deactivates the manager
        $this->post(route('admin.logout'));
        $this->actingAs($superAdmin, 'admin')
            ->post(route('admin.admins.toggle-status', $manager->id))
            ->assertRedirect(route('admin.admins.index'));

        $manager->refresh();
        $this->assertSame(AdminStatus::DISABLED, $manager->status);

        // Disabled manager cannot log in
        $this->post(route('admin.logout'));
        $this->post(route('admin.login.store'), [
            'identifier' => 'manager@taphoa.local',
            'password' => 'Manager123',
        ])->assertSessionHasErrors('identifier');

        $this->assertGuest('admin');
    }

    public function test_super_admin_cannot_be_disabled(): void
    {
        $superAdmin = Admin::query()->where('email', 'admin@taphoa.local')->sole();
        $otherAdmin = Admin::query()->create([
            'name' => 'Other Admin',
            'email' => 'other@taphoa.local',
            'password' => 'Pass12345',
            'is_super_admin' => false,
            'status' => AdminStatus::ACTIVE,
        ]);

        $this->actingAs($otherAdmin, 'admin')
            ->post(route('admin.admins.toggle-status', $superAdmin->id))
            ->assertForbidden();

        $superAdmin->refresh();
        $this->assertSame(AdminStatus::ACTIVE, $superAdmin->status);
    }
}
