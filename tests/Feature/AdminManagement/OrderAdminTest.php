<?php

declare(strict_types=1);

namespace Tests\Feature\AdminManagement;

use Carbon\CarbonImmutable;

class OrderAdminTest extends AdminManagementTestCase
{
    public function test_channel_payment_status_and_text_filters(): void
    {
        $a = $this->customer('Khách Online', '0966666661');
        $b = $this->customer('Khách Quầy', '0966666662');
        $online = $this->order($a, ['channel' => 'ONLINE', 'payment_status' => 'UNPAID']);
        $pos = $this->order($b, ['channel' => 'POS', 'fulfilment_type' => 'COUNTER', 'status' => 'COMPLETED', 'payment_status' => 'PAID']);
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')->get(route('admin.orders.index'))
            ->assertSee($online->code)->assertSee($pos->code);
        $this->actingAs($admin, 'admin')->get(route('admin.orders.index', ['channel' => 'POS']))
            ->assertSee($pos->code)->assertDontSee($online->code);
        $this->actingAs($admin, 'admin')->get(route('admin.orders.index', ['payment_status' => 'UNPAID']))
            ->assertSee($online->code)->assertDontSee($pos->code);
        $this->actingAs($admin, 'admin')->get(route('admin.orders.index', ['q' => '0966666662']))
            ->assertSee($pos->code)->assertDontSee($online->code);
        $this->actingAs($admin, 'admin')->get(route('admin.orders.index', ['q' => $online->code]))
            ->assertSee($online->code)->assertDontSee($pos->code);
        $this->actingAs($admin, 'admin')->get(route('admin.orders.index', ['channel' => 'BOGUS']))
            ->assertSessionHasErrors('channel');
    }

    public function test_date_range_uses_shop_time_zone(): void
    {
        $c = $this->customer('Khách Ngày', '0966666663');
        // 2026-12-01 20:00 UTC = 2026-12-02 03:00 Vietnam time.
        $edge = $this->order($c, ['ordered_at' => CarbonImmutable::parse('2026-12-01 20:00:00', 'UTC')]);
        $earlier = $this->order($c, ['ordered_at' => CarbonImmutable::parse('2026-11-20 05:00:00', 'UTC')]);
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')->get(route('admin.orders.index', ['from' => '2026-12-02', 'to' => '2026-12-02']))
            ->assertSee($edge->code)->assertDontSee($earlier->code);
        $this->actingAs($admin, 'admin')->get(route('admin.orders.index', ['from' => '2026-12-01', 'to' => '2026-12-01']))
            ->assertDontSee($edge->code);
    }

    public function test_cancellation_requires_reason_and_appears_in_cancelled_list(): void
    {
        $c = $this->customer('Khách Hủy', '0966666664');
        $order = $this->order($c);
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')->post(route('admin.orders.cancel', $order->id), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->assertSame('PENDING', $order->fresh()->status->value ?? $order->fresh()->status);

        $this->actingAs($admin, 'admin')->post(route('admin.orders.cancel', $order->id), ['reason' => 'Khách đổi ý'])->assertRedirect();

        $this->actingAs($admin, 'admin')->get(route('admin.orders.index', ['status' => 'CANCELLED']))
            ->assertSee($order->code)->assertSee('Khách đổi ý')->assertSee('Lý do hủy');
    }

    public function test_pagination_limits_page_size(): void
    {
        $c = $this->customer('Khách Nhiều', '0966666665');
        for ($i = 0; $i < 25; $i++) {
            $this->order($c);
        }

        $page1 = $this->actingAs($this->superAdmin(), 'admin')->get(route('admin.orders.index'))->getContent();
        $this->assertSame(20, substr_count((string) $page1, 'ON-T'));
        $page2 = $this->actingAs($this->superAdmin(), 'admin')->get(route('admin.orders.index', ['page' => 2]))->getContent();
        $this->assertSame(5, substr_count((string) $page2, 'ON-T'));
    }
}
