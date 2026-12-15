@php
    $mediaDisk = config('filesystems.media_disk', 'public');
    $totalQty = array_sum(array_map(static fn ($i): int => $i->quantity, $receipt->items));
@endphp
<x-layouts.admin
    :title="'Phiếu nhập kho '.$receipt->code"
    :breadcrumbs="[
        ['label' => 'Kho'],
        ['label' => 'Nhập hàng', 'url' => route('admin.goods-receipts.index')],
        ['label' => $receipt->code],
    ]"
>
    <x-slot:actions>
        <x-admin.button :href="route('admin.goods-receipts.index')" variant="secondary" icon="ti-arrow-left">Danh sách phiếu nhập</x-admin.button>
    </x-slot:actions>

    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <x-admin.card title="Thông tin phiếu nhập">
                <dl class="row mb-0">
                    <dt class="col-5 text-secondary">Mã phiếu</dt>
                    <dd class="col-7"><code>{{ $receipt->code }}</code></dd>

                    <dt class="col-5 text-secondary">Trạng thái</dt>
                    <dd class="col-7"><span class="badge bg-green-lt">{{ $receipt->status->label() }}</span></dd>

                    <dt class="col-5 text-secondary">Nhà cung cấp</dt>
                    <dd class="col-7">{{ $receipt->supplierName ?? '—' }}</dd>

                    <dt class="col-5 text-secondary">Số hóa đơn NCC</dt>
                    <dd class="col-7">{{ $receipt->supplierInvoiceNo ?: '—' }}</dd>

                    <dt class="col-5 text-secondary">Đơn mua hàng (PO)</dt>
                    <dd class="col-7">
                        @if ($receipt->purchaseOrderCode)
                            <code>{{ $receipt->purchaseOrderCode }}</code>
                        @else
                            —
                        @endif
                    </dd>

                    <dt class="col-5 text-secondary">Ghi chú</dt>
                    <dd class="col-7">{{ $receipt->note ?: '—' }}</dd>
                </dl>
            </x-admin.card>
        </div>

        <div class="col-md-6">
            <x-admin.card title="Thông tin tiếp nhận &amp; hạch toán">
                <dl class="row mb-0">
                    <dt class="col-5 text-secondary">Người nhập kho</dt>
                    <dd class="col-7 fw-semibold">{{ $receipt->createdByAdminName ?? 'Admin #'.$receipt->createdByAdminId }}</dd>

                    <dt class="col-5 text-secondary">Người hạch toán</dt>
                    <dd class="col-7">{{ $receipt->postedByAdminName ?? ($receipt->postedByAdminId ? 'Admin #'.$receipt->postedByAdminId : '—') }}</dd>

                    <dt class="col-5 text-secondary">Ngày giờ nhập kho</dt>
                    <dd class="col-7">@datetime($receipt->receivedAt)</dd>

                    <dt class="col-5 text-secondary">Ngày giờ hạch toán</dt>
                    <dd class="col-7">@datetime($receipt->postedAt)</dd>

                    <dt class="col-5 text-secondary">Số mặt hàng</dt>
                    <dd class="col-7">{{ count($receipt->items) }} dòng ({{ number_format($totalQty) }} đơn vị)</dd>

                    <dt class="col-5 text-secondary">Tổng giá trị</dt>
                    <dd class="col-7 fw-bold text-primary fs-4">@money($receipt->totalAmount)</dd>
                </dl>
            </x-admin.card>
        </div>
    </div>

    <div class="mb-3">
        <x-admin.card title="Danh sách mặt hàng đã nhập">
            <x-admin.table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Sản phẩm / Biến thể</th>
                        <th>SKU</th>
                        <th>Đơn vị</th>
                        <th>Mã lô &amp; Hạn sử dụng</th>
                        <th class="text-end">Số lượng</th>
                        <th class="text-end">Đơn giá nhập</th>
                        <th class="text-end">Thành tiền</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($receipt->items as $idx => $item)
                        <tr>
                            <td class="text-secondary">{{ $idx + 1 }}</td>
                            <td>
                                <div class="fw-semibold">{{ $item->productName }}</div>
                                @if ($item->variantName)
                                    <div class="small text-secondary">{{ $item->variantName }}</div>
                                @endif
                            </td>
                            <td><code>{{ $item->sku ?: '—' }}</code></td>
                            <td>
                                {{ $item->unitName }}
                                @if ($item->conversionFactor > 1)
                                    <span class="badge bg-azure-lt ms-1">×{{ $item->conversionFactor }}</span>
                                @endif
                            </td>
                            <td class="small">
                                <div><code>{{ $item->batchCode ?: '—' }}</code></div>
                                @if ($item->manufacturedOn || $item->expiresOn)
                                    <div class="text-secondary">
                                        @if ($item->manufacturedOn)
                                            NSX: {{ $item->manufacturedOn->format('d/m/Y') }}
                                        @endif
                                        @if ($item->manufacturedOn && $item->expiresOn)
                                            ·
                                        @endif
                                        @if ($item->expiresOn)
                                            HSD: {{ $item->expiresOn->format('d/m/Y') }}
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="text-end">
                                <span class="fw-semibold">{{ number_format($item->quantity) }}</span>
                                @if ($item->conversionFactor > 1)
                                    <div class="small text-secondary">= {{ number_format($item->basisQuantity) }} ĐV cơ sở</div>
                                @endif
                            </td>
                            <td class="text-end">@money($item->unitCost)</td>
                            <td class="text-end fw-semibold">@money($item->lineTotal)</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="7" class="text-end text-secondary">Tạm tính</td>
                        <td class="text-end">@money($receipt->subtotalAmount)</td>
                    </tr>
                    @if (! $receipt->discountAmount->isZero())
                        <tr>
                            <td colspan="7" class="text-end text-secondary">Chiết khấu</td>
                            <td class="text-end text-danger">-@money($receipt->discountAmount)</td>
                        </tr>
                    @endif
                    <tr class="fw-bold">
                        <td colspan="7" class="text-end">Tổng cộng phiếu nhập</td>
                        <td class="text-end text-primary fs-4">@money($receipt->totalAmount)</td>
                    </tr>
                </tfoot>
            </x-admin.table>
        </x-admin.card>
    </div>

    <x-admin.card :title="'Ảnh xác nhận nhập kho ('.count($receipt->images).')'">
        @if (count($receipt->images) === 0)
            <div class="text-secondary small mb-3">Chưa có ảnh xác nhận nào cho phiếu nhập kho này.</div>
        @else
            <div class="row g-3 mb-3">
                @foreach ($receipt->images as $img)
                    @php
                        $imgUrl = Storage::disk($mediaDisk)->url($img->path);
                        $imgLabel = $img->caption ?: ($img->originalName ?: 'Ảnh xác nhận #'.$img->sortOrder);
                    @endphp
                    <div class="col-6 col-sm-4 col-md-3 col-lg-2">
                        <div class="border rounded p-2 h-100 d-flex flex-column bg-white">
                            <a
                                href="{{ $imgUrl }}"
                                class="d-block mb-2 rounded overflow-hidden bg-light js-receipt-lightbox-trigger"
                                data-src="{{ $imgUrl }}"
                                data-title="{{ $imgLabel }}"
                                data-meta="{{ ($img->uploadedByAdminName ? 'Tải lên bởi '.$img->uploadedByAdminName : 'Ảnh xác nhận').' · '.$img->createdAt->timezone(config('shop.display_timezone', 'Asia/Ho_Chi_Minh'))->format('d/m/Y H:i') }}"
                            >
                                <img
                                    src="{{ $imgUrl }}"
                                    alt="{{ $imgLabel }}"
                                    style="width: 100%; height: 120px; object-fit: cover; display: block;"
                                    loading="lazy"
                                >
                            </a>
                            <div class="small fw-semibold text-truncate" title="{{ $imgLabel }}">{{ $imgLabel }}</div>
                            <div class="small text-secondary mt-auto">
                                {{ $img->uploadedByAdminName ?? 'Hệ thống' }} · @datetime($img->createdAt)
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @if (auth('admin')->user()?->can('inventory.receipt.create'))
            <hr class="my-3">
            <form method="post" action="{{ route('admin.goods-receipts.images.store', $receipt->id) }}" enctype="multipart/form-data">
                @csrf
                <div class="row g-2 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="append-receipt-images">Tải bổ sung ảnh xác nhận</label>
                        <input
                            id="append-receipt-images"
                            type="file"
                            name="images[]"
                            multiple
                            required
                            accept="image/jpeg,image/png,image/webp"
                            class="form-control @error('images') is-invalid @enderror @error('images.*') is-invalid @enderror"
                        >
                        @error('images')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                        @error('images.*')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-4">
                        <x-admin.input name="caption" label="Chú thích ảnh (tùy chọn)" placeholder="VD: Phiếu giao hàng ký nhận" />
                    </div>
                    <div class="col-md-2">
                        <x-admin.button type="submit" variant="primary" icon="ti-upload" class="w-100">Tải lên</x-admin.button>
                    </div>
                </div>
                <div class="form-hint mt-1">Chỉ đính kèm thêm ảnh chứng từ; không thay đổi số lượng tồn kho hay số liệu kế toán của phiếu đã hạch toán.</div>
            </form>
        @endif
    </x-admin.card>

    {{-- Lightbox Modal --}}
    <div id="receipt-lightbox-modal" class="d-none position-fixed top-0 start-0 w-100 h-100 align-items-center justify-content-center p-3" style="z-index: 1080; background: rgba(15, 23, 42, .8);">
        <div class="bg-white rounded shadow-lg overflow-hidden" style="max-width: 960px; width: 100%; max-height: 92vh; display: flex; flex-direction: column;">
            <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                <div>
                    <div class="fw-semibold" id="receipt-lightbox-title"></div>
                    <div class="small text-secondary" id="receipt-lightbox-meta"></div>
                </div>
                <button type="button" class="btn btn-sm btn-ghost-secondary" id="receipt-lightbox-close" aria-label="Đóng">
                    <i class="ti ti-x fs-2"></i>
                </button>
            </div>
            <div class="p-3 bg-dark text-center overflow-auto" style="flex: 1;">
                <img id="receipt-lightbox-img" src="" alt="" style="max-width: 100%; max-height: 75vh; object-fit: contain;">
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            (function () {
                const modal = document.getElementById('receipt-lightbox-modal');
                const imgEl = document.getElementById('receipt-lightbox-img');
                const titleEl = document.getElementById('receipt-lightbox-title');
                const metaEl = document.getElementById('receipt-lightbox-meta');
                const closeBtn = document.getElementById('receipt-lightbox-close');

                function closeModal() {
                    modal.classList.add('d-none');
                    modal.classList.remove('d-flex');
                    imgEl.src = '';
                }

                document.querySelectorAll('.js-receipt-lightbox-trigger').forEach(function (link) {
                    link.addEventListener('click', function (e) {
                        e.preventDefault();
                        imgEl.src = link.dataset.src || link.href;
                        imgEl.alt = link.dataset.title || '';
                        titleEl.textContent = link.dataset.title || '';
                        metaEl.textContent = link.dataset.meta || '';
                        modal.classList.remove('d-none');
                        modal.classList.add('d-flex');
                    });
                });

                closeBtn?.addEventListener('click', closeModal);
                modal?.addEventListener('click', function (e) {
                    if (e.target === modal) closeModal();
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && modal && !modal.classList.contains('d-none')) {
                        closeModal();
                    }
                });
            })();
        </script>
    @endpush
</x-layouts.admin>
