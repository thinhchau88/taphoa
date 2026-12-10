<x-layouts.admin :title="'Đơn POS ' . $order->code" :breadcrumbs="[['label' => 'POS', 'url' => route('pos.index')], ['label' => 'Lịch sử', 'url' => route('pos.orders.index')], ['label' => $order->code]]">
    <x-slot:actions>
        <x-admin.button :href="route('pos.orders.receipt', $order->id)" target="_blank" variant="primary" icon="ti-printer">In lại hóa đơn</x-admin.button>
    </x-slot:actions>

    <div class="row g-3">
        <div class="col-lg-8">
            <x-admin.card title="Chi tiết hàng hóa" class="mb-3">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Sản phẩm</th>
                            <th>Đơn vị</th>
                            <th class="text-end">SL</th>
                            <th class="text-end">Đơn giá</th>
                            <th class="text-end">Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($order->items as $item)
                            <tr>
                                <td><code>{{ $item->sku }}</code></td>
                                <td>{{ $item->productName }}</td>
                                <td>{{ $item->unitName }}</td>
                                <td class="text-end">{{ $item->quantity }}</td>
                                <td class="text-end">@money($item->unitPrice)</td>
                                <td class="text-end fw-bold">@money($item->netAmount)</td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-admin.table>
                <div class="mt-3 text-end">
                    <div>Tạm tính: <strong>@money($order->itemsSubtotal)</strong></div>
                    <div>Giảm giá: <strong>@money($order->orderDiscountAmount)</strong></div>
                    <div class="fs-5">Tổng cộng: <strong class="text-primary">@money($order->grandTotal)</strong></div>
                    <div class="small text-secondary">Đã thu: @money($order->paidAmount) | Còn nợ: @money($order->creditAmount)</div>
                </div>
            </x-admin.card>

            <x-admin.card title="Giao dịch thanh toán">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Mã phiếu</th>
                            <th>Phương thức</th>
                            <th>Số tiền</th>
                            <th>Trạng thái</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($orderPayments as $p)
                            <tr>
                                <td><code>{{ $p->code }}</code></td>
                                <td>{{ $p->paymentMethodCode }}</td>
                                <td class="fw-semibold">@money($p->amount)</td>
                                <td><span class="badge bg-{{ $p->status->badgeVariant() }}-lt">{{ $p->status->label() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-secondary py-3">Đơn ghi nợ hoàn toàn.</td></tr>
                        @endforelse
                    </tbody>
                </x-admin.table>
            </x-admin.card>
        </div>

        <div class="col-lg-4">
            <x-admin.card title="Thông tin đơn POS" class="mb-3">
                <div class="mb-2"><strong>Trạng thái:</strong> <span class="badge bg-{{ $order->status->badgeVariant() }}-lt">{{ $order->status->label() }}</span></div>
                <div class="mb-2"><strong>Thanh toán:</strong> <span class="badge bg-{{ $order->paymentStatus->badgeVariant() }}-lt">{{ $order->paymentStatus->label() }}</span></div>
                <div class="mb-2"><strong>Khách hàng:</strong> {{ $order->customerName }}</div>
                <div class="mb-2 small text-secondary">Nhóm: {{ $order->customerGroupName }} | Bảng giá: {{ $order->priceListName }}</div>
            </x-admin.card>

            @if ($order->status->value !== 'CANCELLED' && auth('admin')->user()?->can('order.cancel'))
                <x-admin.card title="Hủy đơn POS">
                    <form method="POST" action="{{ route('pos.orders.cancel', $order->id) }}">
                        @csrf
                        <div class="mb-2">
                            <input type="text" name="reason" class="form-control" placeholder="Lý do hủy đơn POS..." required>
                        </div>
                        <x-admin.button type="submit" variant="danger" class="w-100">Hủy đơn &amp; Hoàn kho</x-admin.button>
                    </form>
                </x-admin.card>
            @endif
        </div>
    </div>
</x-layouts.admin>
