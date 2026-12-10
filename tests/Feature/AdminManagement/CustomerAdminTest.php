<?php

declare(strict_types=1);

namespace Tests\Feature\AdminManagement;

use App\Modules\Customer\Models\CustomerAddress;
use App\Modules\Customer\Models\CustomerGroup;
use App\Modules\Order\Contracts\OrderDirectory;
use Carbon\CarbonImmutable;

class CustomerAdminTest extends AdminManagementTestCase
{
    public function test_search_by_name_phone_email_and_saved_address(): void
    {
        $a = $this->customer('Nguyễn Văn An', '0911111111', 'an@example.com');
        $b = $this->customer('Trần Thị Bình', '0922222222', 'binh@example.com');
        CustomerAddress::query()->create([
            'customer_id' => $b->id, 'recipient_name' => 'Bình', 'phone' => '0922222222',
            'address_line' => '12 Lê Lợi', 'province' => 'Đà Nẵng', 'is_default' => true,
        ]);
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')->get(route('admin.customers.index', ['q' => 'an@example']))
            ->assertSee('Nguyễn Văn An')->assertDontSee('Trần Thị Bình');
        $this->actingAs($admin, 'admin')->get(route('admin.customers.index', ['q' => '0922']))
            ->assertSee('Trần Thị Bình')->assertDontSee('Nguyễn Văn An');
        $this->actingAs($admin, 'admin')->get(route('admin.customers.index', ['q' => 'Đà Nẵng']))
            ->assertSee('Trần Thị Bình')->assertDontSee('Nguyễn Văn An');
        $this->assertNotNull($a);
    }

    public function test_search_finds_customer_by_order_delivery_address_snapshot(): void
    {
        $a = $this->customer('Khách A', '0933333331');
        $this->customer('Khách B', '0933333332');
        $this->order($a, ['delivery_address' => '99 Hai Bà Trưng', 'delivery_province' => 'Hà Nội']);

        $this->actingAs($this->superAdmin(), 'admin')
            ->get(route('admin.customers.index', ['q' => 'Hai Bà Trưng']))
            ->assertSee('Khách A')->assertDontSee('Khách B');
    }

    public function test_filter_by_group_and_status(): void
    {
        $this->customer('Lẻ Một', '0944444441');
        $this->customer('Sỉ Hai', '0944444442', null, CustomerGroup::CODE_WHOLESALE);
        $wholesaleId = CustomerGroup::query()->where('code', CustomerGroup::CODE_WHOLESALE)->value('id');

        $this->actingAs($this->superAdmin(), 'admin')
            ->get(route('admin.customers.index', ['group_id' => $wholesaleId]))
            ->assertSee('Sỉ Hai')->assertDontSee('Lẻ Một');

        $this->actingAs($this->superAdmin(), 'admin')
            ->get(route('admin.customers.index', ['status' => 'LOCKED']))
            ->assertDontSee('Sỉ Hai');
    }

    public function test_customer_detail_shows_order_statistics_and_total_purchased(): void
    {
        $c = $this->customer('Khách Thống Kê', '0955555551');
        $this->order($c, ['status' => 'COMPLETED', 'grand_total' => '300000.00', 'returned_amount' => '50000.00']);
        $this->order($c, ['status' => 'COMPLETED', 'grand_total' => '200000.00']);
        $this->order($c, ['status' => 'CANCELLED', 'grand_total' => '900000.00']);
        $this->order($c, ['status' => 'PENDING', 'grand_total' => '70000.00']);

        $stats = app(OrderDirectory::class)->customerStats($c->id);
        $this->assertSame(4, $stats->orderCount);
        $this->assertSame(2, $stats->completedCount);
        $this->assertSame(1, $stats->cancelledCount);
        $this->assertSame(1, $stats->openCount);
        $this->assertSame('450000.00', $stats->totalPurchased);

        $this->actingAs($this->superAdmin(), 'admin')
            ->get(route('admin.customers.show', $c->id))
            ->assertOk()->assertSee('Thống kê đơn hàng')->assertSee('Lịch sử công nợ')->assertSee('Lịch sử thanh toán');
    }

    public function test_cashier_detail_hides_debt_history_but_shows_payments(): void
    {
        $c = $this->customer('Khách Kín', '0955555552');

        $this->actingAs($this->cashier(), 'admin')
            ->get(route('admin.customers.show', $c->id))
            ->assertOk()->assertDontSee('Lịch sử công nợ')->assertSee('Lịch sử thanh toán');
    }

    public function test_group_change_requires_reason_and_is_recorded(): void
    {
        $c = $this->customer('Khách Đổi Nhóm', '0955555553');
        $wholesaleId = CustomerGroup::query()->where('code', CustomerGroup::CODE_WHOLESALE)->value('id');
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')->post(route('admin.customers.change-group', $c->id), ['customer_group_id' => $wholesaleId, 'reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin, 'admin')->post(route('admin.customers.change-group', $c->id), ['customer_group_id' => $wholesaleId, 'reason' => 'Đại lý'])
            ->assertRedirect();
        $this->assertSame($wholesaleId, $c->fresh()->customer_group_id);

        $this->actingAs($admin, 'admin')->get(route('admin.customers.show', $c->id))->assertSee('Đại lý');
        $this->assertNotNull(CarbonImmutable::now());
    }
}
