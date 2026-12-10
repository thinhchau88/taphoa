<?php

declare(strict_types=1);

namespace Tests\Feature\AdminManagement;

use App\Modules\Category\Contracts\CategoryCatalog;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Setting\Contracts\SettingReader;
use App\Modules\Setting\Models\Setting;
use Illuminate\Support\Facades\DB;

class PricingAndSettingsAdminTest extends AdminManagementTestCase
{
    public function test_price_list_create_validates_period_and_shows_validity(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')->post(route('admin.price-lists.store'), [
            'code' => 'TET', 'name' => 'Giá Tết', 'starts_at' => '2027-01-10T08:00', 'ends_at' => '2027-01-05T08:00',
        ])->assertSessionHasErrors('ends_at');

        $this->actingAs($admin, 'admin')->post(route('admin.price-lists.store'), [
            'code' => 'TET', 'name' => 'Giá Tết', 'starts_at' => '2027-01-05T08:00', 'ends_at' => '2027-01-10T08:00', 'is_active' => 1,
        ])->assertRedirect(route('admin.price-lists.index'));

        $list = PriceList::query()->where('code', 'TET')->sole();
        // Entered as shop time (UTC+7) → stored in UTC.
        $this->assertSame('2027-01-05 01:00:00', $list->starts_at->utc()->format('Y-m-d H:i:s'));

        $this->actingAs($admin, 'admin')->get(route('admin.price-lists.index'))->assertSee('05/01/2027 08:00');
        $this->actingAs($admin, 'admin')->get(route('admin.price-lists.edit', $list->id))->assertOk()->assertSee('2027-01-05T08:00');
    }

    public function test_quantity_tiers_are_monotonic_and_price_history_is_listed(): void
    {
        $admin = $this->superAdmin();
        $unitId = $this->createSellableUnit();
        $list = PriceList::query()->where('code', 'RETAIL')->sole();

        $this->actingAs($admin, 'admin')->post(route('admin.price-lists.items.store', $list->id), [
            'product_variant_unit_id' => $unitId, 'min_quantity' => 1, 'price' => 10000,
        ])->assertRedirect();
        $this->actingAs($admin, 'admin')->post(route('admin.price-lists.items.store', $list->id), [
            'product_variant_unit_id' => $unitId, 'min_quantity' => 10, 'price' => 9000,
        ])->assertRedirect();

        // A higher tier may not cost more than a lower one.
        $this->actingAs($admin, 'admin')->post(route('admin.price-lists.items.store', $list->id), [
            'product_variant_unit_id' => $unitId, 'min_quantity' => 20, 'price' => 12000,
        ])->assertSessionHas('error');
        $this->assertSame(2, DB::table('price_list_items')->where('product_variant_unit_id', $unitId)->count());

        // Re-pricing keeps history.
        $this->actingAs($admin, 'admin')->post(route('admin.price-lists.items.store', $list->id), [
            'product_variant_unit_id' => $unitId, 'min_quantity' => 1, 'price' => 10500, 'change_reason' => 'Tăng giá',
        ])->assertRedirect();

        $this->actingAs($admin, 'admin')->get(route('admin.price-lists.edit', [$list->id, 'unit' => $unitId]))
            ->assertOk()->assertSee('Lịch sử giá')->assertSee('Tăng giá');
    }

    public function test_default_price_list_assignment_for_customer_group(): void
    {
        $admin = $this->superAdmin();
        $list = PriceList::query()->where('code', 'WHOLESALE')->sole();
        $group = CustomerGroup::query()->where('code', CustomerGroup::CODE_RETAIL)->sole();

        $this->actingAs($admin, 'admin')->put(route('admin.customer-groups.update', $group->id), [
            'name' => 'Khách lẻ', 'default_price_list_id' => $list->id, 'is_active' => 1,
        ])->assertRedirect(route('admin.customer-groups.index'));

        $this->assertSame($list->id, $group->fresh()->default_price_list_id);
        $this->actingAs($admin, 'admin')->get(route('admin.customer-groups.index'))->assertOk()->assertSee('Lưu');
    }

    public function test_settings_update_is_validated_and_audited(): void
    {
        $admin = $this->superAdmin();
        $timeout = Setting::query()->where('group', 'order')->where('key', 'gateway_payment_timeout_minutes')->sole();
        $name = Setting::query()->where('group', 'store')->where('key', 'name')->sole();

        $this->actingAs($admin, 'admin')->get(route('admin.settings.index'))->assertOk()->assertSee('store.name');

        $this->actingAs($admin, 'admin')->put(route('admin.settings.update'), ['settings' => [$timeout->id => 'abc']])
            ->assertSessionHas('error');
        $this->assertSame('30', $timeout->fresh()->value);

        $this->actingAs($admin, 'admin')->put(route('admin.settings.update'), ['settings' => [$timeout->id => '45', $name->id => 'Tạp Hóa Mới']])
            ->assertRedirect(route('admin.settings.index'));

        $this->assertSame('45', $timeout->fresh()->value);
        $this->assertSame('Tạp Hóa Mới', app(SettingReader::class)->string('store.name'));
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'setting.updated')->count());
    }

    public function test_encrypted_settings_are_never_listed_or_changed(): void
    {
        $secret = Setting::query()->create(['group' => 'payment', 'key' => 'momo_secret', 'value' => encrypt('TOP-SECRET'), 'type' => 'STRING', 'is_encrypted' => true]);
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')->get(route('admin.settings.index'))
            ->assertDontSee('momo_secret')->assertDontSee('TOP-SECRET');

        $before = $secret->value;
        $this->actingAs($admin, 'admin')->put(route('admin.settings.update'), ['settings' => [$secret->id => 'hacked']]);
        $this->assertSame($before, $secret->fresh()->value);
    }

    private function createSellableUnit(): int
    {
        $admin = $this->superAdmin();
        $cat = app(CategoryCatalog::class)->create(['name' => 'Đồ khô'], $admin->id, $admin->name);
        $product = app(ProductCatalog::class)->createProduct([
            'name' => 'Mì gói Hảo Hảo', 'category_id' => $cat->id, 'product_type' => 'SIMPLE',
            'sku' => 'MI-HH-01', 'status' => 'ACTIVE',
        ], $admin->id, $admin->name);

        return (int) $product->defaultVariant()?->basisUnit()?->id;
    }
}
