<x-layouts.admin :title="'Đơn hàng ' . $order->code" :breadcrumbs="[['label' => 'Bán hàng'], ['label' => 'Đơn hàng', 'url' => route('admin.orders.index')], ['label' => $order->code]]">
    <div class="row g-3">
        <div class="col-lg-8">
            <x-admin.card title="Sản phẩm trong đơn" class="mb-3">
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
                                <td>
                                    <div class="fw-semibold">{{ $item->productName }}</div>
                                    <div class="small text-secondary">{{ $item->variantName }}</div>
                                </td>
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
                    <div>Phí giao hàng: <strong>@money($order->shippingFee)</strong></div>
                    <div class="fs-5 mt-1">Tổng cộng: <strong class="text-primary">@money($order->grandTotal)</strong></div>
                    <div class="small text-secondary">Đã thu: @money($order->paidAmount) | Còn lại: @money($order->outstandingAmount())</div>
                </div>
            </x-admin.card>

            <x-admin.card title="Lịch sử thanh toán">
                <x-admin.table>
                    <thead>
                        <tr>
                            <th>Mã phiếu</th>
                            <th>Phương thức</th>
                            <th>Số tiền</th>
                            <th>Trạng thái</th>
                            <th>Tham chiếu</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($orderPayments as $p)
                            <tr>
                                <td><code>{{ $p->code }}</code></td>
                                <td>{{ $p->paymentMethodCode }}</td>
                                <td class="fw-semibold">@money($p->amount)</td>
                                <td><span class="badge bg-{{ $p->status->badgeVariant() }}-lt">{{ $p->status->label() }}</span></td>
                                <td class="small">{{ $p->referenceNo ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-3">Chưa có giao dịch thanh toán.</td></tr>
                        @endforelse
                    </tbody>
                </x-admin.table>
            </x-admin.card>
        </div>

        <div class="col-lg-4">
            <x-admin.card title="Trạng thái & Thông tin" class="mb-3">
                <div class="mb-2"><strong>Kênh:</strong> {{ $order->channel->label() }} ({{ $order->fulfilmentType->label() }})</div>
                <div class="mb-2"><strong>Trạng thái đơn:</strong> <span class="badge bg-{{ $order->status->badgeVariant() }}-lt">{{ $order->status->label() }}</span></div>
                <div class="mb-2"><strong>Thanh toán:</strong> <span class="badge bg-{{ $order->paymentStatus->badgeVariant() }}-lt">{{ $order->paymentStatus->label() }}</span></div>
                <div class="mb-2"><strong>Kho:</strong> {{ $order->inventoryStatus->label() }}</div>
                <div class="mb-2"><strong>Công nợ:</strong> {{ $order->debtStatus->label() }} (@money($order->creditAmount))</div>
                <hr>
                <div class="mb-1"><strong>Khách hàng:</strong> {{ $order->customerName }}</div>
                <div class="mb-1 small text-secondary">Nhóm: {{ $order->customerGroupName }} | Bảng giá: {{ $order->priceListName }}</div>
                @if ($order->deliveryAddress)
                    <div class="mt-2 small"><strong>Giao tới:</strong> {{ $order->deliveryRecipientName }} ({{ $order->deliveryPhone }}) - {{ $order->deliveryAddress }}</div>
                @endif
            </x-admin.card>

            @if (!$order->status->isTerminal())
                @if (auth('admin')->user()?->can('orders.update') && count($allowedTransitions) > 0)
                    <x-admin.card title="Chuyển trạng thái" class="mb-3">
                        <form method="POST" action="{{ route('admin.orders.transition', $order->id) }}">
                            @csrf
                            <div class="mb-2">
                                <select name="to_status" class="form-select">
                                    @foreach ($allowedTransitions as $next)
                                        <option value="{{ $next->value }}">{{ $next->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-2">
                                <input type="text" name="note" class="form-control" placeholder="Ghi chú chuyển trạng thái">
                            </div>
                            <x-admin.button type="submit" variant="primary" class="w-100">Cập nhật trạng thái</x-admin.button>
                        </form>
                    </x-admin.card>
                @endif

                @if (auth('admin')->user()?->can('payment.record') && $order->outstandingAmount() !== '0.00')
                    <x-admin.card title="Ghi nhận thanh toán" class="mb-3">
                        <form method="POST" action="{{ route('admin.orders.payments.record', $order->id) }}">
                            @csrf
                            <div class="mb-2">
                                <select name="method_code" class="form-select">
                                    <option value="CASH">Tiền mặt</option>
                                    <option value="BANK_TRANSFER">Chuyển khoản</option>
                                </select>
                            </div>
                            <div class="mb-2">
                                <input type="number" name="amount" step="1" min="1" value="{{ (int) $order->outstandingAmount() }}" class="form-control" required>
                            </div>
                            <div class="mb-2">
                                <input type="text" name="reference_no" class="form-control" placeholder="Mã tham chiếu (nếu có)">
                            </div>
                            <x-admin.button type="submit" variant="success" class="w-100">Ghi nhận tiền vào</x-admin.button>
                        </form>
                    </x-admin.card>
                @endif

                @if (auth('admin')->user()?->can('order.cancel'))
                    <x-admin.card title="Hủy đơn hàng">
                        <form method="POST" action="{{ route('admin.orders.cancel', $order->id) }}">
                            @csrf
                            <div class="mb-2">
                                <input type="text" name="reason" class="form-control" placeholder="Lý do hủy đơn..." required>
                            </div>
                            <x-admin.button type="submit" variant="danger" class="w-100">Hủy đơn hàng</x-admin.button>
                        </form>
                    </x-admin.card>
                @endif
            @endif
        </div>
    </div>
</x-layouts.admin>
