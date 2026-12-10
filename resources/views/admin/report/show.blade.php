@php
    use App\Shared\Money\Money;
@endphp
<x-layouts.admin :title="$definition->title" :breadcrumbs="[['label' => 'Báo cáo', 'url' => route('admin.reports.index')], ['label' => $definition->title]]">
    <div class="row row-cards">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <p class="text-secondary">{{ $definition->description }}</p>
                    <form method="GET" action="{{ route('admin.reports.show', ['key' => $definition->key]) }}" class="row g-2 align-items-end">
                        @if ($definition->supports('range'))
                            <div class="col-auto"><label class="form-label mb-1">Từ ngày</label><input type="date" name="from" value="{{ $filters->range->from }}" class="form-control"></div>
                            <div class="col-auto"><label class="form-label mb-1">Đến ngày</label><input type="date" name="to" value="{{ $filters->range->to }}" class="form-control"></div>
                        @endif
                        @if ($definition->supports('channel'))
                            <div class="col-auto"><label class="form-label mb-1">Kênh</label>
                                <select name="channel" class="form-select">
                                    <option value="">Tất cả</option>
                                    <option value="ONLINE" @selected($filters->channel === 'ONLINE')>Online</option>
                                    <option value="POS" @selected($filters->channel === 'POS')>POS</option>
                                </select></div>
                        @endif
                        @if ($definition->supports('method'))
                            <div class="col-auto"><label class="form-label mb-1">Phương thức</label>
                                <select name="method" class="form-select">
                                    <option value="">Tất cả</option>
                                    @foreach (['CASH', 'COD', 'BANK_TRANSFER', 'MOMO', 'ZALOPAY', 'CREDIT'] as $m)
                                        <option value="{{ $m }}" @selected($filters->method === $m)>{{ $m }}</option>
                                    @endforeach
                                </select></div>
                        @endif
                        @if ($definition->supports('status'))
                            <div class="col-auto"><label class="form-label mb-1">Trạng thái</label>
                                <input type="text" name="status" value="{{ $filters->status }}" class="form-control" placeholder="VD: PENDING" maxlength="30"></div>
                        @endif
                        @if ($definition->supports('type'))
                            <div class="col-auto"><label class="form-label mb-1">Loại giao dịch</label>
                                <input type="text" name="type" value="{{ $filters->type }}" class="form-control" placeholder="VD: RECEIPT" maxlength="30"></div>
                        @endif
                        @if ($definition->supports('q'))
                            <div class="col-auto"><label class="form-label mb-1">Tìm kiếm</label><input type="text" name="q" value="{{ $filters->q }}" class="form-control" maxlength="100"></div>
                        @endif
                        @if ($definition->supports('threshold'))
                            <div class="col-auto"><label class="form-label mb-1">Ngưỡng tồn (≤)</label><input type="number" min="0" name="threshold" value="{{ $filters->threshold }}" class="form-control" placeholder="Theo cài đặt"></div>
                        @endif
                        @if ($definition->supports('days'))
                            <div class="col-auto"><label class="form-label mb-1">Cận hạn trong (ngày)</label><input type="number" min="0" name="days" value="{{ $filters->days }}" class="form-control" placeholder="Theo cài đặt"></div>
                        @endif
                        @if ($definition->supports('include_empty'))
                            <div class="col-auto"><label class="form-check mt-4"><input type="checkbox" class="form-check-input" name="include_empty" value="1" @checked($filters->includeEmpty)><span class="form-check-label">Gồm cả dòng hết hàng</span></label></div>
                        @endif
                        <div class="col-auto"><button type="submit" class="btn btn-primary">Xem báo cáo</button></div>
                        @if ($canExport)
                            <div class="col-auto"><a class="btn btn-outline-secondary" href="{{ route('admin.reports.export', ['key' => $definition->key] + $exportQuery) }}">Xuất CSV</a></div>
                        @endif
                    </form>
                    @if ($definition->note)
                        <div class="text-secondary small mt-3">Lưu ý: {{ $definition->note }}</div>
                    @endif
                </div>
            </div>
        </div>

        @if ($totals !== [] || $extra !== [])
            <div class="col-12">
                <div class="card"><div class="card-body d-flex flex-wrap gap-4" data-report-totals>
                    @foreach ($definition->columns as $column)
                        @if (array_key_exists($column['key'], $totals))
                            <div>
                                <div class="subheader">Tổng: {{ $column['label'] }}</div>
                                <div class="h3 mb-0" data-total="{{ $column['key'] }}">{{ $runner->display($totals[$column['key']], $column['type']) }}</div>
                            </div>
                        @endif
                    @endforeach
                    @foreach ($extra as $label => $amount)
                        <div>
                            <div class="subheader">{{ $label }}</div>
                            <div class="h3 mb-0">{{ Money::fromDecimal($amount)->format() }}</div>
                        </div>
                    @endforeach
                </div></div>
            </div>
        @endif

        <div class="col-12">
            <x-admin.card>
                <x-slot:flush>
                    <x-admin.table
                        :headers="array_map(fn ($c) => ['label' => $c['label'], 'numeric' => in_array($c['type'], ['money', 'int', 'percent'], true)], $definition->columns)"
                        :empty="$rows->isEmpty()" empty-text="Không có dữ liệu trong khoảng đã chọn.">
                        @foreach ($rows as $row)
                            <tr>
                                @foreach ($definition->columns as $column)
                                    @php $masked = ($column['sensitive'] ?? false) && ! $canSeeContacts; @endphp
                                    <td class="{{ in_array($column['type'], ['money', 'int', 'percent'], true) ? 'is-numeric' : '' }}">{{ $runner->display($row->{$column['key']} ?? null, $column['type'], $masked) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </x-admin.table>
                </x-slot:flush>
                <x-slot:footer>{{ $rows->links() }}</x-slot:footer>
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
