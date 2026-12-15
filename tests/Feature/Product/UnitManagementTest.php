<?php

declare(strict_types=1);

namespace Tests\Feature\Product;

use App\Modules\Admin\Models\Admin;
use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Product\Enums\ProductStatus;
use App\Modules\Product\Models\Unit;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UnitManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    public function test_admin_can_create_update_delete_units_and_cannot_delete_unit_in_use(): void
    {
        $admin = Admin::query()->where('email', 'admin@taphoa.local')->sole();

        // 1. Index renders seeded units
        $this->actingAs($admin, 'admin')
            ->get(route('admin.units.index'))
            ->assertOk()
            ->assertSee('Thùng 24')
            ->assertSee('THUNG24');

        // 2. Create "Thùng 12" with auto-generated code THUNG12
        $this->actingAs($admin, 'admin')
            ->post(route('admin.units.store'), [
                'name' => 'Thùng 12',
                'symbol' => 'thùng',
            ])
            ->assertRedirect(route('admin.units.index'))
            ->assertSessionHas('success');

        /** @var Unit $thung12 */
        $thung12 = Unit::query()->where('code', 'THUNG12')->firstOrFail();
        $this->assertSame('Thùng 12', $thung12->name);
        $this->assertSame('thùng', $thung12->symbol);
        $this->assertTrue(DB::table('audit_logs')->where('action', 'unit.created')->where('auditable_id', $thung12->id)->exists());

        // 3. Duplicate code is rejected gracefully
        $this->actingAs($admin, 'admin')
            ->from(route('admin.units.index'))
            ->post(route('admin.units.store'), [
                'name' => 'Thùng 12 mới',
                'code' => 'thung12',
            ])
            ->assertRedirect(route('admin.units.index'))
            ->assertSessionHas('error');

        // 4. Update name & symbol
        $this->actingAs($admin, 'admin')
            ->put(route('admin.units.update', $thung12->id), [
                'name' => 'Thùng 12 lon',
                'symbol' => 'thùng 12',
            ])
            ->assertRedirect(route('admin.units.index'))
            ->assertSessionHas('success');

        $thung12->refresh();
        $this->assertSame('Thùng 12 lon', $thung12->name);
        $this->assertSame('thùng 12', $thung12->symbol);

        // 5. Attach unit to a product → deletion must be blocked
        /** @var CategoryCatalog $categories */
        $categories = app(CategoryCatalog::class);
        /** @var ProductCatalog $products */
        $products = app(ProductCatalog::class);
        $cat = $categories->create(['name' => 'Nước giải khát test unit'], $admin->id, $admin->name);
        $products->createProduct([
            'category_id' => $cat->id,
            'name' => 'Trà xanh test unit',
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'UNIT-TEST-01',
            'unit_id' => $thung12->id,
        ], $admin->id, $admin->name);

        $this->actingAs($admin, 'admin')
            ->from(route('admin.units.index'))
            ->delete(route('admin.units.destroy', $thung12->id))
            ->assertRedirect(route('admin.units.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('units', ['id' => $thung12->id]);

        // 6. Unused unit can be deleted cleanly
        $this->actingAs($admin, 'admin')
            ->post(route('admin.units.store'), ['name' => 'Vỉ 4'])
            ->assertRedirect(route('admin.units.index'));
        $vi4 = Unit::query()->where('code', 'VI4')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->delete(route('admin.units.destroy', $vi4->id))
            ->assertRedirect(route('admin.units.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('units', ['id' => $vi4->id]);
    }

    public function test_cashier_without_product_permissions_cannot_manage_units(): void
    {
        $cashier = Admin::query()->create([
            'name' => 'Thu ngân test unit',
            'email' => 'cashier-unit-test@taphoa.local',
            'password' => Hash::make('secret123'),
            'status' => 'ACTIVE',
        ]);
        $cashierRoleId = DB::table('roles')->where('code', 'CASHIER')->value('id');
        if ($cashierRoleId !== null) {
            DB::table('admin_roles')->insert([
                'admin_id' => $cashier->id,
                'role_id' => (int) $cashierRoleId,
                'created_at' => now(),
            ]);
        }

        $this->actingAs($cashier, 'admin')->get(route('admin.units.index'))->assertOk();
        $this->actingAs($cashier, 'admin')->post(route('admin.units.store'), ['name' => 'Bịch'])->assertForbidden();
        $firstUnitId = (int) Unit::query()->value('id');
        $this->actingAs($cashier, 'admin')->put(route('admin.units.update', $firstUnitId), ['name' => 'X'])->assertForbidden();
        $this->actingAs($cashier, 'admin')->delete(route('admin.units.destroy', $firstUnitId))->assertForbidden();

        $noRoleAdmin = Admin::query()->create([
            'name' => 'Nhân viên chưa phân quyền',
            'email' => 'norole-unit-test@taphoa.local',
            'password' => Hash::make('secret123'),
            'status' => 'ACTIVE',
        ]);
        $this->actingAs($noRoleAdmin, 'admin')->get(route('admin.units.index'))->assertForbidden();
    }
}
