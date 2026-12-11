@php
    use App\Shared\Money\Money;
    $fin = $data->financial;
    $money = fn (string $v): string => Money::fromDecimal($v)->format();
    $num = fn (int $v): string => number_format($v, 0, ',', '.');
@endphp
<x-layouts.admin title="Bảng điều khiển" :breadcrumbs="[['label' => 'Tổng quan']]">
    <div class="row row-cards">
        <div class="col-12">
            <div class="card">
                <div class="card-body d-flex flex-wrap align-items-center gap-3">
                    <div class="me-auto">
                        <h3 class="card-title mb-1">Xin chào, {{ $adminName }}</h3>
                        <div class="text-secondary small">
                            Số liệu từ {{ \Carbon\CarbonImmutable::parse($data->range->from)->format('d/m/Y') }}
                            đến {{ \Carbon\CarbonImmutable::parse($data->range->to)->format('d/m/Y') }}
                            @if ($isSuperAdmin) · Quyền Super Admin @endif
                        </div>
                    </div>
                    <div class="btn-list">
                        @foreach ($presets as $label => [$pFrom, $pTo])
                            <a href="{{ route('admin.dashboard', ['from' => $pFrom, 'to' => $pTo]) }}"
                               class="btn btn-sm {{ $data->range->from === $pFrom && $data->range->to === $pTo ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</a>
                        @endforeach
                    </div>
                    <form method="GET" action="{{ route('admin.dashboard') }}" class="d-flex flex-wrap align-items-center gap-2">
                        <input type="date" name="from" value="{{ $data->range->from }}" class="form-control form-control-sm w-auto" aria-label="Từ ngày">
                        <span class="text-secondary">–</span>
                        <input type="date" name="to" value="{{ $data->range->to }}" class="form-control form-control-sm w-auto" aria-label="Đến ngày">
                        <button type="submit" class="btn btn-sm btn-primary">Xem</button>
                    </form>
                </div>
            </div>
        </div>

        @if ($fin)
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body">
                    <div class="subheader">Tổng doanh thu thuần</div>
                    <div class="h1 mb-1" data-metric="net-revenue">{{ $money($fin['net_revenue']) }}</div>
                    <div class="text-secondary small">{{ $num($fin['completed_orders']) }} đơn đã bàn giao · phí giao hàng {{ $money($fin['shipping_income']) }}</div>
                </div></div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body">
                    <div class="subheader">Doanh thu Online</div>
                    <div class="h1 mb-1" data-metric="online-revenue">{{ $money($fin['online_revenue']) }}</div>
                    <div class="subheader mt-2">Doanh thu POS</div>
                    <div class="h2 mb-0" data-metric="pos-revenue">{{ $money($fin['pos_revenue']) }}</div>
                </div></div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body">
                    <div class="subheader">Lợi nhuận gộp</div>
                    <div class="h1 mb-1" data-metric="gross-profit">{{ $money($fin['gross_profit']) }}</div>
                    <div class="text-secondary small">Giá vốn {{ $money($fin['cogs']) }} · biên {{ number_format((float) $fin['margin_percent'], 2, ',', '.') }}%</div>
                </div></div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body">
                    <div class="subheader">Tiền đã thu (ròng)</div>
                    <div class="h1 mb-1" data-metric="net-collected">{{ $money($fin['net_collected']) }}</div>
                    <div class="text-secondary small">
                        Bán hàng {{ $money($fin['collected_sales']) }} · Thu nợ {{ $money($fin['collected_debt']) }} · Hoàn tiền −{{ $money($fin['refunds_paid']) }}
                    </div>
                </div></div>
            </div>
        @endif

        @if ($data->debt)
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body">
                    <div class="subheader">Công nợ phải thu</div>
                    <div class="h1 mb-1 text-danger" data-metric="outstanding-debt">{{ $money($data->debt['outstanding_debt']) }}</div>
                    <div class="text-secondary small">{{ $num($data->debt['debtors']) }} khách đang nợ (tính đến hiện tại)</div>
                </div></div>
            </div>
        @endif

        @if ($data->orders)
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body">
                    <div class="subheader">Tổng số đơn</div>
                    <div class="h1 mb-1" data-metric="orders">{{ $num($data->orders['placed']) }}</div>
                    <div class="text-secondary small">Online {{ $num($data->orders['online']) }} · POS {{ $num($data->orders['pos']) }} · Đã hủy {{ $num($data->orders['cancelled']) }}</div>
                </div></div>
            </div>
        @endif

        @if ($data->customers)
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body">
                    <div class="subheader">Khách hàng</div>
                    <div class="h1 mb-1" data-metric="customers">{{ $num($data->customers['total']) }}</div>
                    <div class="text-secondary small">{{ $num($data->customers['new']) }} khách mới trong kỳ</div>
                </div></div>
            </div>
        @endif

        @if ($data->stock)
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body">
                    <div class="subheader">Cảnh báo kho</div>
                    <div class="h2 mb-1">
                        <a href="{{ route('admin.reports.show', ['key' => 'low-stock']) }}" data-metric="low-stock">{{ $num($data->stock['low_stock']) }}</a> sắp hết
                        ·
                        <a href="{{ route('admin.reports.show', ['key' => 'expiry']) }}" data-metric="expiring">{{ $num($data->stock['expiring']) }}</a> cận hạn
                    </div>
                    <div class="text-secondary small">{{ $num($data->stock['expired']) }} lô đã hết hạn còn tồn · ngưỡng ≤ {{ $data->stock['threshold'] }}, cận hạn {{ $data->stock['warning_days'] }} ngày</div>
                </div></div>
            </div>
        @endif

        @if ($fin)
            <div class="col-lg-8">
                <x-admin.card title="Doanh thu và lợi nhuận gộp theo ngày">
                    @include('admin.report.partials.revenue-chart', ['series' => $data->revenueSeries, 'from' => $data->range->from, 'to' => $data->range->to])
                </x-admin.card>
            </div>
            <div class="col-lg-4">
                <x-admin.card title="Tiền thu theo phương thức">
                    @php $maxMethod = max(1, ...array_map(fn ($m) => abs((float) $m['value']), $data->paymentMethods ?: [['value' => 1]])); @endphp
                    @forelse ($data->paymentMethods as $m)
                        <div class="mb-3">
                            <div class="d-flex justify-content-between small"><span>{{ $m['label'] }}</span><span>{{ $money($m['value']) }}</span></div>
                            <div class="progress progress-sm"><div class="progress-bar" style="width: {{ round(max((float) $m['value'], 0) / $maxMethod * 100) }}%"></div></div>
                        </div>
                    @empty
                        <div class="text-secondary">Chưa có giao dịch trong kỳ.</div>
                    @endforelse
                </x-admin.card>
            </div>
            <div class="col-12">
                <x-admin.card title="Sản phẩm bán chạy (theo doanh thu thuần)">
                    <x-slot:flush>
                        <x-admin.table :headers="['Sản phẩm', ['label' => 'Số lượng', 'numeric' => true], ['label' => 'Doanh thu thuần', 'numeric' => true]]" :empty="$data->topProducts === []" empty-text="Chưa có đơn hàng trong kỳ.">
                            @foreach ($data->topProducts as $p)
                                <tr>
                                    <td>{{ $p['label'] }}</td>
                                    <td class="is-numeric">{{ $num($p['quantity']) }}</td>
                                    <td class="is-numeric">{{ $money($p['revenue']) }}</td>
                                </tr>
                            @endforeach
                        </x-admin.table>
                    </x-slot:flush>
                </x-admin.card>
            </div>
        @endif

        @if ($canOpenReports)
            <div class="col-12 text-end"><a href="{{ route('admin.reports.index') }}" class="btn btn-outline-primary">Xem tất cả báo cáo</a></div>
        @endif
    </div>
</x-layouts.admin>
