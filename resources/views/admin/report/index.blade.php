<x-layouts.admin title="Báo cáo" :breadcrumbs="[['label' => 'Báo cáo']]">
    <div class="row row-cards">
        @foreach ([['Báo cáo tài chính', $financial], ['Báo cáo tồn kho', $inventory]] as [$heading, $group])
            @if ($group !== [])
                <div class="col-12"><h3 class="mb-0">{{ $heading }}</h3></div>
                @foreach ($group as $definition)
                    <div class="col-md-6 col-xl-4">
                        <div class="card h-100">
                            <div class="card-body">
                                <h4 class="card-title"><a href="{{ route('admin.reports.show', ['key' => $definition->key]) }}">{{ $definition->title }}</a></h4>
                                <p class="text-secondary mb-0">{{ $definition->description }}</p>
                            </div>
                        </div>
                    </div>
                @endforeach
            @endif
        @endforeach
        <div class="col-12 text-secondary small">
            Doanh thu và lợi nhuận được tính theo quy tắc đã duyệt (docs/financial-calculations.md): ghi nhận khi bàn giao hàng, giá vốn theo lô đã xuất, thu nợ không phải doanh thu.
            @unless ($canExport) Tài khoản của bạn chưa có quyền xuất dữ liệu (CSV). @endunless
        </div>
    </div>
</x-layouts.admin>
