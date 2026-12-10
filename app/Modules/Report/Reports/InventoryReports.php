<?php

declare(strict_types=1);

namespace App\Modules\Report\Reports;

use App\Modules\Setting\Contracts\SettingReader;
use App\Shared\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Inventory report definitions. Stock quantities and cost come from the stock projections
 * (inventory_stocks, inventory_batch_balances) and the immutable ledger (inventory_transactions).
 */
final class InventoryReports
{
    private const PERMISSION = 'inventory.view';

    public function __construct(
        private readonly BusinessTime $time,
        private readonly SettingReader $settings,
    ) {}

    /**
     * @return list<ReportDefinition>
     */
    public function all(): array
    {
        $unitColumns = [
            ['key' => 'product', 'label' => 'Sản phẩm', 'type' => 'text'],
            ['key' => 'sku', 'label' => 'SKU', 'type' => 'text'],
            ['key' => 'unit', 'label' => 'Đơn vị', 'type' => 'text'],
        ];

        return [
            new ReportDefinition(
                key: 'stock-on-hand',
                title: 'Tồn kho hiện tại',
                description: 'Tồn kho, số lượng đang giữ chỗ và khả dụng theo từng đơn vị bán (mỗi đơn vị được tồn kho độc lập).',
                group: 'inventory',
                permission: self::PERMISSION,
                columns: [
                    ...$unitColumns,
                    ['key' => 'on_hand', 'label' => 'Tồn', 'type' => 'int'],
                    ['key' => 'reserved', 'label' => 'Giữ chỗ', 'type' => 'int'],
                    ['key' => 'available', 'label' => 'Khả dụng', 'type' => 'int'],
                    ['key' => 'average_cost', 'label' => 'Giá vốn BQ / đơn vị', 'type' => 'money'],
                    ['key' => 'total_cost', 'label' => 'Giá trị tồn', 'type' => 'money'],
                ],
                query: fn (ReportFilters $f): Builder => $this->stocks($f)
                    ->when(! $f->includeEmpty, fn (Builder $q) => $q->where('s.on_hand_quantity', '>', 0))
                    ->selectRaw('p.name AS product, COALESCE(pvu.sku, pv.sku) AS sku, u.name AS unit, s.on_hand_quantity AS on_hand,
                        s.reserved_quantity AS reserved, s.available_quantity AS available, s.average_unit_cost AS average_cost, s.total_cost AS total_cost')
                    ->orderBy('p.name')->orderBy('s.id'),
                filters: ['q', 'include_empty'],
                sum: ['on_hand', 'reserved', 'available', 'total_cost'],
                note: 'Số lượng của các đơn vị khác nhau không được cộng gộp trong báo cáo này; tổng chỉ có ý nghĩa cho cùng một đơn vị.',
            ),
            new ReportDefinition(
                key: 'stock-valuation',
                title: 'Giá trị tồn kho',
                description: 'Giá trị tồn kho = tổng giá vốn còn lại của các lô (inventory_batch_balances.total_cost), theo sản phẩm.',
                group: 'inventory',
                permission: self::PERMISSION,
                columns: [
                    ['key' => 'category', 'label' => 'Danh mục', 'type' => 'text'],
                    ['key' => 'product', 'label' => 'Sản phẩm', 'type' => 'text'],
                    ['key' => 'batches', 'label' => 'Số lô còn hàng', 'type' => 'int'],
                    ['key' => 'total_cost', 'label' => 'Giá trị tồn', 'type' => 'money'],
                ],
                query: fn (ReportFilters $f): Builder => DB::table('inventory_batch_balances AS b')
                    ->join('product_variants AS pv', 'pv.id', '=', 'b.product_variant_id')
                    ->join('products AS p', 'p.id', '=', 'pv.product_id')
                    ->join('categories AS c', 'c.id', '=', 'p.category_id')
                    ->where('b.on_hand_quantity', '>', 0)
                    ->when($f->q !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                        ->where('p.name', 'like', '%'.$this->escapeLike((string) $f->q).'%')
                        ->orWhere('pv.sku', 'like', '%'.$this->escapeLike((string) $f->q).'%')))
                    ->selectRaw('MAX(c.name) AS category, MAX(p.name) AS product, COUNT(DISTINCT b.inventory_batch_id) AS batches, SUM(b.total_cost) AS total_cost')
                    ->groupBy('p.id')
                    ->orderByDesc('total_cost')->orderBy('p.id'),
                filters: ['q'],
                sum: ['total_cost'],
            ),
            new ReportDefinition(
                key: 'batches',
                title: 'Chi tiết lô hàng',
                description: 'Từng lô theo đơn vị: hạn sử dụng, tồn, giữ chỗ và giá trị.',
                group: 'inventory',
                permission: self::PERMISSION,
                columns: [
                    ['key' => 'batch_code', 'label' => 'Mã lô', 'type' => 'text'],
                    ...$unitColumns,
                    ['key' => 'expires_on', 'label' => 'Hạn sử dụng', 'type' => 'date'],
                    ['key' => 'status', 'label' => 'Trạng thái lô', 'type' => 'text'],
                    ['key' => 'on_hand', 'label' => 'Tồn', 'type' => 'int'],
                    ['key' => 'reserved', 'label' => 'Giữ chỗ', 'type' => 'int'],
                    ['key' => 'total_cost', 'label' => 'Giá trị', 'type' => 'money'],
                ],
                query: fn (ReportFilters $f): Builder => $this->balances($f)
                    ->when(! $f->includeEmpty, fn (Builder $q) => $q->where('b.on_hand_quantity', '>', 0))
                    ->when($f->status !== null, fn (Builder $q) => $q->where('ib.status', $f->status))
                    ->selectRaw('ib.batch_code AS batch_code, p.name AS product, COALESCE(pvu.sku, pv.sku) AS sku, u.name AS unit,
                        ib.expires_on AS expires_on, ib.status AS status, b.on_hand_quantity AS on_hand, b.reserved_quantity AS reserved, b.total_cost AS total_cost')
                    ->orderByRaw('ib.expires_on IS NULL')->orderBy('ib.expires_on')->orderBy('b.id'),
                filters: ['q', 'status', 'include_empty'],
                sum: ['on_hand', 'reserved', 'total_cost'],
            ),
            new ReportDefinition(
                key: 'expiry',
                title: 'Hàng hết hạn & cận hạn',
                description: 'Lô còn tồn đã hết hạn hoặc sẽ hết hạn trong số ngày cảnh báo (mặc định theo Cài đặt kho).',
                group: 'inventory',
                permission: self::PERMISSION,
                columns: [
                    ['key' => 'batch_code', 'label' => 'Mã lô', 'type' => 'text'],
                    ...$unitColumns,
                    ['key' => 'expires_on', 'label' => 'Hạn sử dụng', 'type' => 'date'],
                    ['key' => 'days_left', 'label' => 'Còn (ngày)', 'type' => 'int'],
                    ['key' => 'state', 'label' => 'Tình trạng', 'type' => 'text'],
                    ['key' => 'on_hand', 'label' => 'Tồn', 'type' => 'int'],
                    ['key' => 'total_cost', 'label' => 'Giá trị rủi ro', 'type' => 'money'],
                ],
                query: function (ReportFilters $f): Builder {
                    $today = $this->time->businessDate();
                    $days = $f->days ?? $this->settings->int('inventory.near_expiry_warning_days', 30);
                    $until = CarbonImmutable::parse($today)->addDays($days)->toDateString();

                    return $this->balances($f)
                        ->where('b.on_hand_quantity', '>', 0)
                        ->whereNotNull('ib.expires_on')
                        ->where('ib.expires_on', '<=', $until)
                        ->selectRaw(
                            "ib.batch_code AS batch_code, p.name AS product, COALESCE(pvu.sku, pv.sku) AS sku, u.name AS unit, ib.expires_on AS expires_on,
                             DATEDIFF(ib.expires_on, ?) AS days_left,
                             CASE WHEN ib.expires_on < ? THEN 'Hết hạn' ELSE 'Cận hạn' END AS state,
                             b.on_hand_quantity AS on_hand, b.total_cost AS total_cost",
                            [$today, $today],
                        )
                        ->orderBy('ib.expires_on')->orderBy('b.id');
                },
                filters: ['q', 'days'],
                sum: ['on_hand', 'total_cost'],
            ),
            new ReportDefinition(
                key: 'low-stock',
                title: 'Hàng sắp hết',
                description: 'Đơn vị có số lượng khả dụng không vượt quá ngưỡng (mặc định theo Cài đặt kho).',
                group: 'inventory',
                permission: self::PERMISSION,
                columns: [
                    ...$unitColumns,
                    ['key' => 'on_hand', 'label' => 'Tồn', 'type' => 'int'],
                    ['key' => 'reserved', 'label' => 'Giữ chỗ', 'type' => 'int'],
                    ['key' => 'available', 'label' => 'Khả dụng', 'type' => 'int'],
                ],
                query: function (ReportFilters $f): Builder {
                    $threshold = $f->threshold ?? $this->settings->int('inventory.low_stock_threshold', 10);

                    return $this->stocks($f)
                        ->where('pvu.is_active', true)
                        ->where('s.available_quantity', '<=', $threshold)
                        ->selectRaw('p.name AS product, COALESCE(pvu.sku, pv.sku) AS sku, u.name AS unit, s.on_hand_quantity AS on_hand,
                            s.reserved_quantity AS reserved, s.available_quantity AS available')
                        ->orderBy('s.available_quantity')->orderBy('p.name')->orderBy('s.id');
                },
                filters: ['q', 'threshold'],
            ),
            new ReportDefinition(
                key: 'movements',
                title: 'Lịch sử nhập – xuất kho',
                description: 'Sổ cái kho (bất biến): mọi thay đổi tồn kho trong kỳ.',
                group: 'inventory',
                permission: self::PERMISSION,
                columns: [
                    ['key' => 'occurred_at', 'label' => 'Thời gian', 'type' => 'datetime'],
                    ['key' => 'type', 'label' => 'Loại', 'type' => 'text'],
                    ...$unitColumns,
                    ['key' => 'batch_code', 'label' => 'Mã lô', 'type' => 'text'],
                    ['key' => 'on_hand_change', 'label' => 'Δ Tồn', 'type' => 'int'],
                    ['key' => 'reserved_change', 'label' => 'Δ Giữ chỗ', 'type' => 'int'],
                    ['key' => 'cost_change', 'label' => 'Δ Giá trị', 'type' => 'money'],
                    ['key' => 'source', 'label' => 'Chứng từ', 'type' => 'text'],
                    ['key' => 'reason', 'label' => 'Lý do', 'type' => 'text'],
                ],
                query: fn (ReportFilters $f): Builder => DB::table('inventory_transactions AS t')
                    ->join('product_variants AS pv', 'pv.id', '=', 't.product_variant_id')
                    ->join('products AS p', 'p.id', '=', 'pv.product_id')
                    ->join('product_variant_units AS pvu', 'pvu.id', '=', 't.product_variant_unit_id')
                    ->join('units AS u', 'u.id', '=', 'pvu.unit_id')
                    ->join('inventory_batches AS ib', 'ib.id', '=', 't.inventory_batch_id')
                    ->where('t.occurred_at', '>=', $f->range->utcStart())
                    ->where('t.occurred_at', '<', $f->range->utcEnd())
                    ->when($f->type !== null, fn (Builder $q) => $q->where('t.type', $f->type))
                    ->when($f->q !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                        ->where('p.name', 'like', '%'.$this->escapeLike((string) $f->q).'%')
                        ->orWhere('pv.sku', 'like', '%'.$this->escapeLike((string) $f->q).'%')
                        ->orWhere('ib.batch_code', 'like', '%'.$this->escapeLike((string) $f->q).'%')))
                    ->selectRaw("t.occurred_at AS occurred_at, t.type AS type, p.name AS product, COALESCE(pvu.sku, pv.sku) AS sku, u.name AS unit,
                        ib.batch_code AS batch_code, t.on_hand_change AS on_hand_change, t.reserved_change AS reserved_change, t.cost_change AS cost_change,
                        CONCAT(t.source_type, ' #', t.source_id) AS source, t.reason AS reason")
                    ->orderByDesc('t.occurred_at')->orderByDesc('t.id'),
                filters: ['range', 'type', 'q'],
                sum: ['cost_change'],
            ),
        ];
    }

    /** inventory_stocks rows with product, variant, unit. */
    private function stocks(ReportFilters $f): Builder
    {
        return DB::table('inventory_stocks AS s')
            ->join('product_variants AS pv', 'pv.id', '=', 's.product_variant_id')
            ->join('products AS p', 'p.id', '=', 'pv.product_id')
            ->join('product_variant_units AS pvu', 'pvu.id', '=', 's.product_variant_unit_id')
            ->join('units AS u', 'u.id', '=', 'pvu.unit_id')
            ->when($f->q !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('p.name', 'like', '%'.$this->escapeLike((string) $f->q).'%')
                ->orWhere('pv.sku', 'like', '%'.$this->escapeLike((string) $f->q).'%')
                ->orWhere('pvu.sku', 'like', '%'.$this->escapeLike((string) $f->q).'%')));
    }

    /** inventory_batch_balances rows with batch, product, variant, unit. */
    private function balances(ReportFilters $f): Builder
    {
        return DB::table('inventory_batch_balances AS b')
            ->join('inventory_batches AS ib', 'ib.id', '=', 'b.inventory_batch_id')
            ->join('product_variants AS pv', 'pv.id', '=', 'b.product_variant_id')
            ->join('products AS p', 'p.id', '=', 'pv.product_id')
            ->join('product_variant_units AS pvu', 'pvu.id', '=', 'b.product_variant_unit_id')
            ->join('units AS u', 'u.id', '=', 'pvu.unit_id')
            ->when($f->q !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('p.name', 'like', '%'.$this->escapeLike((string) $f->q).'%')
                ->orWhere('pv.sku', 'like', '%'.$this->escapeLike((string) $f->q).'%')
                ->orWhere('ib.batch_code', 'like', '%'.$this->escapeLike((string) $f->q).'%')));
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
