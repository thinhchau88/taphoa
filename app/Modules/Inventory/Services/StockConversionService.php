<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Contracts\StockConversionPort;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Inventory\DTOs\ConvertibleBatchOptionData;
use App\Modules\Inventory\DTOs\StockConversionData;
use App\Modules\Inventory\DTOs\StockConversionItemData;
use App\Modules\Inventory\Enums\BatchStatus;
use App\Modules\Inventory\Enums\InventoryTransactionType;
use App\Modules\Inventory\Events\StockConverted;
use App\Modules\Inventory\Events\StockLevelChanged;
use App\Modules\Inventory\Models\InventoryBatch;
use App\Modules\Inventory\Models\InventoryBatchBalance;
use App\Modules\Inventory\Models\InventoryStock;
use App\Modules\Inventory\Models\InventoryTransaction;
use App\Modules\Inventory\Models\StockConversion;
use App\Modules\Inventory\Models\StockConversionItem;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\BusinessTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator as PaginatorImpl;
use Illuminate\Support\Facades\Event;

final class StockConversionService implements StockConversionPort
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly WarehouseDirectory $warehouses,
        private readonly SequenceGenerator $sequences,
        private readonly AuditLogger $audit,
        private readonly BusinessTime $time,
    ) {}

    /**
     * @param  array{q?: string|null, from?: string|null, to?: string|null, type?: string|null}  $filters
     * @return LengthAwarePaginator<int, StockConversionData>
     */
    public function paginateConversions(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = StockConversion::query()
            ->with(['items.batch', 'reversesConversion', 'reversedByConversion'])
            ->orderByDesc('converted_at')
            ->orderByDesc('id');

        $search = isset($filters['q']) ? trim((string) $filters['q']) : '';
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like): void {
                $q->where('code', 'like', $like)
                    ->orWhere('reason', 'like', $like);
            });
        }

        if (isset($filters['from']) && trim((string) $filters['from']) !== '') {
            $query->where('converted_at', '>=', trim((string) $filters['from']).' 00:00:00');
        }

        if (isset($filters['to']) && trim((string) $filters['to']) !== '') {
            $query->where('converted_at', '<=', trim((string) $filters['to']).' 23:59:59');
        }

        $type = isset($filters['type']) ? trim((string) $filters['type']) : '';
        if ($type === 'original') {
            $query->whereNull('reverses_conversion_id');
        } elseif ($type === 'reversal') {
            $query->whereNotNull('reverses_conversion_id');
        }

        $page = $query->paginate($perPage);
        /** @var list<StockConversion> $models */
        $models = $page->items();
        $dtos = $this->mapConversions($models, includeCanReverse: false);

        return new PaginatorImpl(
            items: $dtos,
            total: $page->total(),
            perPage: $page->perPage(),
            currentPage: $page->currentPage(),
            options: ['path' => $page->path(), 'query' => request()->query()],
        );
    }

    public function findConversion(int $conversionId): ?StockConversionData
    {
        $model = StockConversion::query()
            ->with(['items.batch', 'reversesConversion', 'reversedByConversion'])
            ->find($conversionId);

        if ($model === null) {
            return null;
        }

        $mapped = $this->mapConversions([$model], includeCanReverse: true);

        return $mapped[0] ?? null;
    }

    /**
     * @return list<array{
     *     variant_id: int,
     *     product_name: string,
     *     variant_name: string|null,
     *     sku: string,
     *     units: list<array{id: int, name: string, symbol: string, factor: int, is_active: bool}>
     * }>
     */
    public function listConvertibleVariants(int $limit = 300): array
    {
        $eligibleVariantIds = $this->db->table('product_variant_units as pvu')
            ->join('product_variants as pv', 'pv.id', '=', 'pvu.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->whereNull('p.deleted_at')
            ->groupBy('pvu.product_variant_id')
            ->havingRaw('COUNT(pvu.id) >= 2')
            ->limit($limit)
            ->pluck('pvu.product_variant_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        if ($eligibleVariantIds === []) {
            return [];
        }

        $rows = $this->db->table('product_variant_units as pvu')
            ->join('product_variants as pv', 'pv.id', '=', 'pvu.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->join('units as u', 'u.id', '=', 'pvu.unit_id')
            ->whereIn('pvu.product_variant_id', $eligibleVariantIds)
            ->orderBy('p.name')
            ->orderBy('pv.id')
            ->orderByDesc('pvu.conversion_factor')
            ->orderBy('pvu.id')
            ->select([
                'pv.id as variant_id',
                'pv.name as variant_name',
                'pv.sku',
                'p.name as product_name',
                'pvu.id as unit_id',
                'pvu.conversion_factor',
                'pvu.is_active',
                'u.name as unit_name',
                'u.symbol as unit_symbol',
            ])
            ->get();

        /** @var array<int, array{variant_id: int, product_name: string, variant_name: string|null, sku: string, units: list<array{id: int, name: string, symbol: string, factor: int, is_active: bool}>}> $grouped */
        $grouped = [];
        foreach ($rows as $row) {
            $vid = (int) $row->variant_id;
            if (! isset($grouped[$vid])) {
                $grouped[$vid] = [
                    'variant_id' => $vid,
                    'product_name' => (string) $row->product_name,
                    'variant_name' => $row->variant_name !== null ? (string) $row->variant_name : null,
                    'sku' => (string) $row->sku,
                    'units' => [],
                ];
            }
            $grouped[$vid]['units'][] = [
                'id' => (int) $row->unit_id,
                'name' => (string) $row->unit_name,
                'symbol' => (string) $row->unit_symbol,
                'factor' => (int) $row->conversion_factor,
                'is_active' => (bool) $row->is_active,
            ];
        }

        return array_values($grouped);
    }

    /**
     * @return list<ConvertibleBatchOptionData>
     */
    public function listConvertibleBatches(int $variantId, int $sourceUnitId): array
    {
        $warehouseId = $this->warehouses->defaultWarehouseId();
        $today = $this->time->businessDate();

        $rows = $this->db->table('inventory_batch_balances as b')
            ->join('inventory_batches as ib', 'ib.id', '=', 'b.inventory_batch_id')
            ->where('b.warehouse_id', $warehouseId)
            ->where('b.product_variant_id', $variantId)
            ->where('b.product_variant_unit_id', $sourceUnitId)
            ->where('ib.status', BatchStatus::ACTIVE->value)
            ->whereRaw('b.on_hand_quantity > b.reserved_quantity')
            ->where(function ($q) use ($today): void {
                $q->whereNull('ib.expires_on')
                    ->orWhere('ib.expires_on', '>=', $today);
            })
            ->orderByRaw('ib.expires_on IS NULL ASC')
            ->orderBy('ib.expires_on')
            ->orderBy('ib.received_at')
            ->orderBy('ib.id')
            ->select([
                'ib.id as batch_id',
                'b.id as balance_id',
                'ib.batch_code',
                'ib.expires_on',
                'ib.received_at',
                'b.on_hand_quantity',
                'b.reserved_quantity',
                'b.total_cost',
            ])
            ->get();

        $options = [];
        foreach ($rows as $index => $row) {
            $onHand = (int) $row->on_hand_quantity;
            $reserved = (int) $row->reserved_quantity;
            $available = max(0, $onHand - $reserved);
            if ($available <= 0) {
                continue;
            }
            $totalCost = Money::fromDecimal((string) $row->total_cost);
            $unitCost = $onHand > 0 ? bcdiv((string) $totalCost->amount(), (string) $onHand, 2) : '0.00';

            $options[] = new ConvertibleBatchOptionData(
                batchId: (int) $row->batch_id,
                balanceId: (int) $row->balance_id,
                batchCode: (string) $row->batch_code,
                expiresOn: $row->expires_on !== null ? (string) $row->expires_on : null,
                receivedAt: (string) $row->received_at,
                onHandQuantity: $onHand,
                reservedQuantity: $reserved,
                availableQuantity: $available,
                totalCost: $totalCost->toDecimal(),
                unitCost: $unitCost,
                isFefoRecommended: $index === 0,
            );
        }

        return $options;
    }

    /**
     * @param  list<array{
     *     batch_id: int,
     *     source_variant_unit_id: int,
     *     target_variant_unit_id: int,
     *     source_quantity: int,
     * }>  $lines
     */
    public function convert(
        array $lines,
        string $reason,
        int $actorAdminId,
        string $actorName,
        ?string $note = null,
        ?int $orderId = null,
        ?string $idempotencyKey = null,
    ): StockConversionData {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new BusinessException('Vui lòng nhập lý do chuyển đổi đơn vị.', 'inventory.conversion_reason_required');
        }

        if ($lines === []) {
            throw new BusinessException('Phiếu chuyển đổi phải có ít nhất một dòng.', 'inventory.conversion_empty');
        }

        $normalizedKey = $this->normalizeIdempotencyKey($idempotencyKey);
        if ($normalizedKey !== null) {
            $existing = StockConversion::query()->where('idempotency_key', $normalizedKey)->first();
            if ($existing !== null) {
                return $this->findConversionOrFail($existing->id);
            }
        }

        // Pre-read unit metadata BEFORE entering transaction/FOR UPDATE to prevent locking product tables.
        $allUnitIds = [];
        foreach ($lines as $line) {
            $allUnitIds[] = (int) $line['source_variant_unit_id'];
            $allUnitIds[] = (int) $line['target_variant_unit_id'];
        }
        $allUnitIds = array_values(array_unique($allUnitIds));
        $unitMeta = $this->loadUnitMetadata($allUnitIds);

        /** @var list<array{
         *     batch_id: int,
         *     variant_id: int,
         *     source_unit_id: int,
         *     source_unit_name: string,
         *     source_factor: int,
         *     source_qty: int,
         *     target_unit_id: int,
         *     target_unit_name: string,
         *     target_factor: int,
         *     target_qty: int,
         *     basis_qty: int,
         * }> $preparedLines */
        $preparedLines = [];

        foreach ($lines as $line) {
            $batchId = (int) $line['batch_id'];
            $sourceUnitId = (int) $line['source_variant_unit_id'];
            $targetUnitId = (int) $line['target_variant_unit_id'];
            $sourceQty = (int) $line['source_quantity'];

            if ($sourceQty <= 0) {
                throw new BusinessException('Số lượng chuyển đổi phải là số nguyên dương.', 'inventory.conversion_invalid_quantity');
            }

            if ($sourceUnitId === $targetUnitId) {
                throw new BusinessException('Đơn vị nguồn và đơn vị đích phải khác nhau.', 'inventory.conversion_same_unit');
            }

            if (! isset($unitMeta[$sourceUnitId])) {
                throw new BusinessException("Không tìm thấy đơn vị nguồn #{$sourceUnitId}.", 'inventory.unit_not_found');
            }

            if (! isset($unitMeta[$targetUnitId])) {
                throw new BusinessException("Không tìm thấy đơn vị đích #{$targetUnitId}.", 'inventory.unit_not_found');
            }

            $src = $unitMeta[$sourceUnitId];
            $tgt = $unitMeta[$targetUnitId];

            if ($src['variant_id'] !== $tgt['variant_id']) {
                throw new BusinessException('Đơn vị nguồn và đơn vị đích phải thuộc cùng một biến thể sản phẩm.', 'inventory.conversion_variant_mismatch');
            }

            if (! $tgt['is_active']) {
                throw new BusinessException("Đơn vị đích '{$tgt['unit_name']}' đã ngừng hoạt động, không thể chuyển đổi sang.", 'inventory.conversion_target_inactive');
            }

            $basisQty = $sourceQty * $src['conversion_factor'];
            if ($basisQty % $tgt['conversion_factor'] !== 0) {
                throw new BusinessException(
                    "Số lượng {$sourceQty} {$src['unit_name']} (hệ số {$src['conversion_factor']}) không chia hết thành số nguyên {$tgt['unit_name']} (hệ số {$tgt['conversion_factor']}).",
                    'inventory.conversion_not_divisible',
                );
            }

            $targetQty = intdiv($basisQty, $tgt['conversion_factor']);

            $preparedLines[] = [
                'batch_id' => $batchId,
                'variant_id' => $src['variant_id'],
                'source_unit_id' => $sourceUnitId,
                'source_unit_name' => $src['unit_name'],
                'source_factor' => $src['conversion_factor'],
                'source_qty' => $sourceQty,
                'target_unit_id' => $targetUnitId,
                'target_unit_name' => $tgt['unit_name'],
                'target_factor' => $tgt['conversion_factor'],
                'target_qty' => $targetQty,
                'basis_qty' => $basisQty,
            ];
        }

        $warehouseId = $this->warehouses->defaultWarehouseId();
        $today = $this->time->businessDate();
        $touchedUnitIds = [];
        $wasCreated = false;

        // Pre-ensure inventory_stocks rows exist before taking row locks (avoids InnoDB gap-lock deadlocks
        // when multiple concurrent workers first touch a unit that has no stock row yet).
        $nowSeed = $this->time->now();
        $stockSeedRows = [];
        foreach ($preparedLines as $pl) {
            $stockSeedRows[$pl['source_unit_id']] = [
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $pl['variant_id'],
                'product_variant_unit_id' => $pl['source_unit_id'],
                'on_hand_quantity' => 0,
                'reserved_quantity' => 0,
                'total_cost' => '0.00',
                'created_at' => $nowSeed,
                'updated_at' => $nowSeed,
            ];
            $stockSeedRows[$pl['target_unit_id']] = [
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $pl['variant_id'],
                'product_variant_unit_id' => $pl['target_unit_id'],
                'on_hand_quantity' => 0,
                'reserved_quantity' => 0,
                'total_cost' => '0.00',
                'created_at' => $nowSeed,
                'updated_at' => $nowSeed,
            ];
        }
        ksort($stockSeedRows);
        $this->db->table('inventory_stocks')->insertOrIgnore(array_values($stockSeedRows));

        try {
            $conversion = $this->db->transaction(function () use (
                $preparedLines,
                $trimmedReason,
                $note,
                $orderId,
                $normalizedKey,
                $actorAdminId,
                $actorName,
                $warehouseId,
                $today,
                $unitMeta,
                &$touchedUnitIds,
                &$wasCreated,
            ): StockConversion {
                if ($normalizedKey !== null) {
                    $existing = StockConversion::query()->where('idempotency_key', $normalizedKey)->first();
                    if ($existing !== null) {
                        return $existing;
                    }
                }

                $now = $this->time->now();

                // 1. Lock inventory_stocks in ascending product_variant_unit_id order (same order as StockAllocationService).
                $unitIdsSorted = [];
                foreach ($preparedLines as $pl) {
                    $unitIdsSorted[$pl['source_unit_id']] = $pl['variant_id'];
                    $unitIdsSorted[$pl['target_unit_id']] = $pl['variant_id'];
                }
                ksort($unitIdsSorted);
                $touchedUnitIds = array_keys($unitIdsSorted);

                /** @var array<int, InventoryStock> $lockedStocks */
                $lockedStocks = [];
                foreach ($unitIdsSorted as $unitId => $variantId) {
                    $lockedStocks[$unitId] = InventoryStock::query()
                        ->where('warehouse_id', $warehouseId)
                        ->where('product_variant_unit_id', $unitId)
                        ->lockForUpdate()
                        ->firstOrFail();
                }

                // 2. Read & validate inventory_batches without FOR UPDATE (avoids lock-order inversion with StockAllocationService).
                $batchIdsSorted = array_values(array_unique(array_map(static fn (array $pl): int => $pl['batch_id'], $preparedLines)));
                sort($batchIdsSorted);

                /** @var array<int, InventoryBatch> $validatedBatches */
                $validatedBatches = [];
                foreach ($batchIdsSorted as $batchId) {
                    $batch = InventoryBatch::query()->find($batchId);
                    if ($batch === null || $batch->warehouse_id !== $warehouseId) {
                        throw new BusinessException("Không tìm thấy lô hàng #{$batchId}.", 'inventory.batch_not_found');
                    }
                    if ($batch->status !== BatchStatus::ACTIVE) {
                        throw new BusinessException("Lô hàng {$batch->batch_code} không ở trạng thái hoạt động ({$batch->status->value}).", 'inventory.batch_not_active');
                    }
                    if ($batch->expires_on !== null && $batch->expires_on->toDateString() < $today) {
                        throw new BusinessException("Lô hàng {$batch->batch_code} đã hết hạn sử dụng ({$batch->expires_on->toDateString()}), không thể chuyển đổi.", 'inventory.batch_expired');
                    }
                    $validatedBatches[$batchId] = $batch;
                }

                // 3. Ensure target balances exist (safe: we hold FOR UPDATE on target unit's inventory_stocks)
                //    and lock all involved balances in deterministic (batch_id ASC, unit_id ASC) order using
                //    locking reads (avoids stale REPEATABLE READ MVCC snapshots of newly inserted balances).
                /** @var list<array{batch_id: int, unit_id: int, is_source: bool, variant_id: int, unit_name: string}> $balanceKeys */
                $balanceKeys = [];
                $seenKeys = [];
                foreach ($preparedLines as $pl) {
                    $batch = $validatedBatches[$pl['batch_id']];
                    if ($batch->product_variant_id !== $pl['variant_id']) {
                        throw new BusinessException("Lô hàng {$batch->batch_code} không thuộc biến thể sản phẩm được chọn.", 'inventory.batch_variant_mismatch');
                    }

                    $this->db->table('inventory_batch_balances')->insertOrIgnore([
                        'warehouse_id' => $warehouseId,
                        'inventory_batch_id' => $pl['batch_id'],
                        'product_variant_id' => $pl['variant_id'],
                        'product_variant_unit_id' => $pl['target_unit_id'],
                        'conversion_factor' => $unitMeta[$pl['target_unit_id']]['conversion_factor'],
                        'on_hand_quantity' => 0,
                        'reserved_quantity' => 0,
                        'total_cost' => '0.00',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $srcPair = $pl['batch_id'].':'.$pl['source_unit_id'];
                    if (! isset($seenKeys[$srcPair])) {
                        $seenKeys[$srcPair] = true;
                        $balanceKeys[] = [
                            'batch_id' => $pl['batch_id'],
                            'unit_id' => $pl['source_unit_id'],
                            'is_source' => true,
                            'variant_id' => $pl['variant_id'],
                            'unit_name' => $pl['source_unit_name'],
                        ];
                    }

                    $tgtPair = $pl['batch_id'].':'.$pl['target_unit_id'];
                    if (! isset($seenKeys[$tgtPair])) {
                        $seenKeys[$tgtPair] = true;
                        $balanceKeys[] = [
                            'batch_id' => $pl['batch_id'],
                            'unit_id' => $pl['target_unit_id'],
                            'is_source' => false,
                            'variant_id' => $pl['variant_id'],
                            'unit_name' => $pl['target_unit_name'],
                        ];
                    }
                }

                usort($balanceKeys, static fn (array $a, array $b): int => [$a['batch_id'], $a['unit_id']] <=> [$b['batch_id'], $b['unit_id']]);

                /** @var array<string, InventoryBatchBalance> $lockedBalancesByPair */
                $lockedBalancesByPair = [];
                foreach ($balanceKeys as $bk) {
                    $bal = InventoryBatchBalance::query()
                        ->where('inventory_batch_id', $bk['batch_id'])
                        ->where('product_variant_unit_id', $bk['unit_id'])
                        ->lockForUpdate()
                        ->first();

                    if ($bal === null) {
                        $batchCode = $validatedBatches[$bk['batch_id']]->batch_code;
                        throw new BusinessException("Lô hàng {$batchCode} không có tồn kho của đơn vị {$bk['unit_name']}.", 'inventory.insufficient_stock');
                    }

                    $lockedBalancesByPair[$bk['batch_id'].':'.$bk['unit_id']] = $bal;
                }

                // 4. Create conversion header.
                $code = $this->sequences->next('STOCK_CONVERSION', 'CV');
                $conversion = StockConversion::query()->create([
                    'code' => $code,
                    'warehouse_id' => $warehouseId,
                    'reason' => $trimmedReason,
                    'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                    'order_id' => $orderId,
                    'reverses_conversion_id' => null,
                    'idempotency_key' => $normalizedKey,
                    'total_cost_moved' => '0.00',
                    'created_by_admin_id' => $actorAdminId,
                    'converted_at' => $now,
                    'created_at' => $now,
                ]);

                $totalCostMoved = Money::zero();

                // 5. Process each line atomically.
                foreach ($preparedLines as $index => $pl) {
                    $srcBalance = $lockedBalancesByPair[$pl['batch_id'].':'.$pl['source_unit_id']];
                    $tgtBalance = $lockedBalancesByPair[$pl['batch_id'].':'.$pl['target_unit_id']];

                    $available = $srcBalance->availableQuantity();
                    if ($available < $pl['source_qty']) {
                        throw new BusinessException(
                            "Không đủ tồn khả dụng cho đơn vị {$pl['source_unit_name']} ở lô {$validatedBatches[$pl['batch_id']]->batch_code} (cần {$pl['source_qty']}, khả dụng {$available}).",
                            'inventory.insufficient_stock',
                        );
                    }

                    $srcCostBefore = Money::fromDecimal($srcBalance->total_cost);
                    $costMoved = $pl['source_qty'] === $srcBalance->on_hand_quantity
                        ? $srcCostBefore
                        : $srcCostBefore->ratio($pl['source_qty'], $srcBalance->on_hand_quantity);

                    // Update source balance
                    $srcBalance->on_hand_quantity -= $pl['source_qty'];
                    $srcBalance->total_cost = $srcCostBefore->subtract($costMoved)->toDecimal();
                    $srcBalance->save();

                    // Update target balance
                    $tgtCostBefore = Money::fromDecimal($tgtBalance->total_cost);
                    $tgtBalance->on_hand_quantity += $pl['target_qty'];
                    $tgtBalance->total_cost = $tgtCostBefore->add($costMoved)->toDecimal();
                    $tgtBalance->save();

                    // Update stock projections
                    $srcStock = $lockedStocks[$pl['source_unit_id']];
                    $srcStock->on_hand_quantity -= $pl['source_qty'];
                    $srcStockCost = Money::fromDecimal($srcStock->total_cost)->subtract($costMoved);
                    $srcStock->total_cost = $srcStockCost->toDecimal();
                    $srcStock->average_unit_cost = $srcStock->on_hand_quantity > 0
                        ? bcdiv((string) $srcStockCost->amount(), (string) $srcStock->on_hand_quantity, 4)
                        : null;
                    $srcStock->save();

                    $tgtStock = $lockedStocks[$pl['target_unit_id']];
                    $tgtStock->on_hand_quantity += $pl['target_qty'];
                    $tgtStockCost = Money::fromDecimal($tgtStock->total_cost)->add($costMoved);
                    $tgtStock->total_cost = $tgtStockCost->toDecimal();
                    $tgtStock->average_unit_cost = $tgtStock->on_hand_quantity > 0
                        ? bcdiv((string) $tgtStockCost->amount(), (string) $tgtStock->on_hand_quantity, 4)
                        : null;
                    $tgtStock->save();

                    $item = StockConversionItem::query()->create([
                        'stock_conversion_id' => $conversion->id,
                        'line_no' => $index + 1,
                        'product_variant_id' => $pl['variant_id'],
                        'inventory_batch_id' => $pl['batch_id'],
                        'source_variant_unit_id' => $pl['source_unit_id'],
                        'source_unit_name' => $pl['source_unit_name'],
                        'source_conversion_factor' => $pl['source_factor'],
                        'source_quantity' => $pl['source_qty'],
                        'target_variant_unit_id' => $pl['target_unit_id'],
                        'target_unit_name' => $pl['target_unit_name'],
                        'target_conversion_factor' => $pl['target_factor'],
                        'target_quantity' => $pl['target_qty'],
                        'basis_quantity' => $pl['basis_qty'],
                        'cost_amount' => $costMoved->toDecimal(),
                        'source_balance_id' => $srcBalance->id,
                        'target_balance_id' => $tgtBalance->id,
                        'created_at' => $now,
                    ]);

                    // Ledger: CONVERT_OUT on source
                    InventoryTransaction::query()->create([
                        'warehouse_id' => $warehouseId,
                        'product_variant_id' => $pl['variant_id'],
                        'inventory_batch_id' => $pl['batch_id'],
                        'inventory_batch_balance_id' => $srcBalance->id,
                        'product_variant_unit_id' => $pl['source_unit_id'],
                        'conversion_factor' => $pl['source_factor'],
                        'type' => InventoryTransactionType::CONVERT_OUT,
                        'on_hand_change' => -$pl['source_qty'],
                        'reserved_change' => 0,
                        'basis_quantity_change' => -$pl['basis_qty'],
                        'cost_change' => $costMoved->multiply(-1)->toDecimal(),
                        'on_hand_after' => $srcBalance->on_hand_quantity,
                        'reserved_after' => $srcBalance->reserved_quantity,
                        'total_cost_after' => $srcBalance->total_cost,
                        'source_type' => 'STOCK_CONVERSION',
                        'source_id' => $conversion->id,
                        'source_line_id' => $item->id,
                        'actor_type' => AuditLogger::ACTOR_ADMIN,
                        'actor_id' => $actorAdminId,
                        'reason' => $trimmedReason,
                        'occurred_at' => $now,
                        'created_at' => $now,
                    ]);

                    // Ledger: CONVERT_IN on target
                    InventoryTransaction::query()->create([
                        'warehouse_id' => $warehouseId,
                        'product_variant_id' => $pl['variant_id'],
                        'inventory_batch_id' => $pl['batch_id'],
                        'inventory_batch_balance_id' => $tgtBalance->id,
                        'product_variant_unit_id' => $pl['target_unit_id'],
                        'conversion_factor' => $pl['target_factor'],
                        'type' => InventoryTransactionType::CONVERT_IN,
                        'on_hand_change' => $pl['target_qty'],
                        'reserved_change' => 0,
                        'basis_quantity_change' => $pl['basis_qty'],
                        'cost_change' => $costMoved->toDecimal(),
                        'on_hand_after' => $tgtBalance->on_hand_quantity,
                        'reserved_after' => $tgtBalance->reserved_quantity,
                        'total_cost_after' => $tgtBalance->total_cost,
                        'source_type' => 'STOCK_CONVERSION',
                        'source_id' => $conversion->id,
                        'source_line_id' => $item->id,
                        'actor_type' => AuditLogger::ACTOR_ADMIN,
                        'actor_id' => $actorAdminId,
                        'reason' => $trimmedReason,
                        'occurred_at' => $now,
                        'created_at' => $now,
                    ]);

                    $totalCostMoved = $totalCostMoved->add($costMoved);
                }

                $conversion->total_cost_moved = $totalCostMoved->toDecimal();
                $conversion->save();

                $this->audit->record(
                    module: 'Inventory',
                    action: 'stock_conversion.created',
                    auditableType: 'STOCK_CONVERSION',
                    auditableId: $conversion->id,
                    new: [
                        'code' => $conversion->code,
                        'lines' => count($preparedLines),
                        'total_cost_moved' => $totalCostMoved->amount(),
                        'order_id' => $orderId,
                    ],
                    reason: $trimmedReason,
                    actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorName],
                );

                $wasCreated = true;

                return $conversion;
            });
        } catch (QueryException $e) {
            if ($normalizedKey !== null && $this->isDuplicateKeyError($e)) {
                $winner = StockConversion::query()->where('idempotency_key', $normalizedKey)->first();
                if ($winner !== null) {
                    return $this->findConversionOrFail($winner->id);
                }
            }

            throw $e;
        }

        if ($wasCreated) {
            Event::dispatch(new StockConverted($conversion->id, $conversion->code, isReversal: false));
            if ($touchedUnitIds !== []) {
                Event::dispatch(new StockLevelChanged($touchedUnitIds));
            }
        }

        return $this->findConversionOrFail($conversion->id);
    }

    public function reverse(
        int $conversionId,
        string $reason,
        int $actorAdminId,
        string $actorName,
        ?string $idempotencyKey = null,
    ): StockConversionData {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new BusinessException('Vui lòng nhập lý do hủy ngược phiếu chuyển đổi.', 'inventory.conversion_reason_required');
        }

        $normalizedKey = $this->normalizeIdempotencyKey($idempotencyKey);
        if ($normalizedKey !== null) {
            $existing = StockConversion::query()->where('idempotency_key', $normalizedKey)->first();
            if ($existing !== null) {
                return $this->findConversionOrFail($existing->id);
            }
        }

        $touchedUnitIds = [];
        $warehouseId = $this->warehouses->defaultWarehouseId();
        $wasCreated = false;

        try {
            $reversal = $this->db->transaction(function () use (
                $conversionId,
                $trimmedReason,
                $normalizedKey,
                $actorAdminId,
                $actorName,
                &$touchedUnitIds,
                &$warehouseId,
                &$wasCreated,
            ): StockConversion {
                if ($normalizedKey !== null) {
                    $existing = StockConversion::query()->where('idempotency_key', $normalizedKey)->first();
                    if ($existing !== null) {
                        return $existing;
                    }
                }

                /** @var StockConversion|null $original */
                $original = StockConversion::query()->with('items')->lockForUpdate()->find($conversionId);
                if ($original === null) {
                    throw new BusinessException("Không tìm thấy phiếu chuyển đổi #{$conversionId}.", 'inventory.conversion_not_found', status: 404);
                }

                if ($original->reverses_conversion_id !== null) {
                    throw new BusinessException('Không thể hủy ngược một phiếu hủy ngược.', 'inventory.conversion_cannot_reverse_reversal');
                }

                if (StockConversion::query()->where('reverses_conversion_id', $original->id)->exists()) {
                    throw new BusinessException('Phiếu chuyển đổi này đã được hủy ngược trước đó.', 'inventory.conversion_already_reversed');
                }

                $warehouseId = $original->warehouse_id;
                $now = $this->time->now();

                // 1. Lock inventory_stocks in ascending product_variant_unit_id order.
                $unitIdsSorted = [];
                foreach ($original->items as $item) {
                    $unitIdsSorted[$item->source_variant_unit_id] = $item->product_variant_id;
                    $unitIdsSorted[$item->target_variant_unit_id] = $item->product_variant_id;
                }
                ksort($unitIdsSorted);
                $touchedUnitIds = array_keys($unitIdsSorted);

                /** @var array<int, InventoryStock> $lockedStocks */
                $lockedStocks = [];
                foreach ($unitIdsSorted as $unitId => $variantId) {
                    InventoryStock::query()->firstOrCreate(
                        ['warehouse_id' => $warehouseId, 'product_variant_unit_id' => $unitId],
                        ['product_variant_id' => $variantId],
                    );
                    $lockedStocks[$unitId] = InventoryStock::query()
                        ->where('warehouse_id', $warehouseId)
                        ->where('product_variant_unit_id', $unitId)
                        ->lockForUpdate()
                        ->firstOrFail();
                }

                // 2. Lock balances in ascending id order (skip FOR UPDATE on inventory_batches to avoid lock-order inversion).
                $balanceIds = [];
                foreach ($original->items as $item) {
                    $balanceIds[] = $item->source_balance_id;
                    $balanceIds[] = $item->target_balance_id;
                }
                $balanceIds = array_values(array_unique($balanceIds));
                sort($balanceIds);

                /** @var array<int, InventoryBatchBalance> $lockedBalances */
                $lockedBalances = [];
                foreach ($balanceIds as $balanceId) {
                    $lockedBalances[$balanceId] = InventoryBatchBalance::query()->lockForUpdate()->findOrFail($balanceId);
                }

                // 3. Validate reversal preconditions for every line before mutating anything.
                foreach ($original->items as $origItem) {
                    $origConvertInTx = InventoryTransaction::query()
                        ->where('source_type', 'STOCK_CONVERSION')
                        ->where('source_id', $original->id)
                        ->where('source_line_id', $origItem->id)
                        ->where('type', InventoryTransactionType::CONVERT_IN->value)
                        ->orderByDesc('id')
                        ->first();

                    if ($origConvertInTx === null) {
                        throw new BusinessException('Không tìm thấy bút toán nhập kho gốc của phiếu chuyển đổi.', 'inventory.conversion_ledger_missing');
                    }

                    $hasSubsequentTx = InventoryTransaction::query()
                        ->where('inventory_batch_balance_id', $origItem->target_balance_id)
                        ->where('id', '>', $origConvertInTx->id)
                        ->exists();

                    if ($hasSubsequentTx) {
                        throw new BusinessException(
                            "Không thể hủy ngược vì số dư đơn vị đích ({$origItem->target_unit_name}) đã phát sinh giao dịch khác sau khi chuyển đổi.",
                            'inventory.conversion_target_moved',
                        );
                    }

                    $origTargetBalance = $lockedBalances[$origItem->target_balance_id];
                    if ($origTargetBalance->availableQuantity() < $origItem->target_quantity) {
                        throw new BusinessException(
                            "Không đủ số lượng khả dụng của đơn vị {$origItem->target_unit_name} để hủy ngược.",
                            'inventory.insufficient_stock',
                        );
                    }
                }

                // 4. Create reversing document restoring EXACT quantities and EXACT original cost.
                $code = $this->sequences->next('STOCK_CONVERSION', 'CV');
                $reversal = StockConversion::query()->create([
                    'code' => $code,
                    'warehouse_id' => $warehouseId,
                    'reason' => $trimmedReason,
                    'note' => "Hủy ngược phiếu {$original->code}",
                    'order_id' => $original->order_id,
                    'reverses_conversion_id' => $original->id,
                    'idempotency_key' => $normalizedKey,
                    'total_cost_moved' => $original->total_cost_moved,
                    'created_by_admin_id' => $actorAdminId,
                    'converted_at' => $now,
                    'created_at' => $now,
                ]);

                foreach ($original->items as $index => $origItem) {
                    $revSourceBalance = $lockedBalances[$origItem->target_balance_id];
                    $revTargetBalance = $lockedBalances[$origItem->source_balance_id];
                    $exactCost = Money::fromDecimal($origItem->cost_amount);

                    // Deduct from original target balance
                    $revSourceCostBefore = Money::fromDecimal($revSourceBalance->total_cost);
                    $revSourceBalance->on_hand_quantity -= $origItem->target_quantity;
                    $revSourceBalance->total_cost = $revSourceCostBefore->subtract($exactCost)->toDecimal();
                    $revSourceBalance->save();

                    // Restore into original source balance
                    $revTargetCostBefore = Money::fromDecimal($revTargetBalance->total_cost);
                    $revTargetBalance->on_hand_quantity += $origItem->source_quantity;
                    $revTargetBalance->total_cost = $revTargetCostBefore->add($exactCost)->toDecimal();
                    $revTargetBalance->save();

                    // Update stock projections
                    $revSrcStock = $lockedStocks[$origItem->target_variant_unit_id];
                    $revSrcStock->on_hand_quantity -= $origItem->target_quantity;
                    $revSrcStockCost = Money::fromDecimal($revSrcStock->total_cost)->subtract($exactCost);
                    $revSrcStock->total_cost = $revSrcStockCost->toDecimal();
                    $revSrcStock->average_unit_cost = $revSrcStock->on_hand_quantity > 0
                        ? bcdiv((string) $revSrcStockCost->amount(), (string) $revSrcStock->on_hand_quantity, 4)
                        : null;
                    $revSrcStock->save();

                    $revTgtStock = $lockedStocks[$origItem->source_variant_unit_id];
                    $revTgtStock->on_hand_quantity += $origItem->source_quantity;
                    $revTgtStockCost = Money::fromDecimal($revTgtStock->total_cost)->add($exactCost);
                    $revTgtStock->total_cost = $revTgtStockCost->toDecimal();
                    $revTgtStock->average_unit_cost = $revTgtStock->on_hand_quantity > 0
                        ? bcdiv((string) $revTgtStockCost->amount(), (string) $revTgtStock->on_hand_quantity, 4)
                        : null;
                    $revTgtStock->save();

                    $revItem = StockConversionItem::query()->create([
                        'stock_conversion_id' => $reversal->id,
                        'line_no' => $index + 1,
                        'product_variant_id' => $origItem->product_variant_id,
                        'inventory_batch_id' => $origItem->inventory_batch_id,
                        'source_variant_unit_id' => $origItem->target_variant_unit_id,
                        'source_unit_name' => $origItem->target_unit_name,
                        'source_conversion_factor' => $origItem->target_conversion_factor,
                        'source_quantity' => $origItem->target_quantity,
                        'target_variant_unit_id' => $origItem->source_variant_unit_id,
                        'target_unit_name' => $origItem->source_unit_name,
                        'target_conversion_factor' => $origItem->source_conversion_factor,
                        'target_quantity' => $origItem->source_quantity,
                        'basis_quantity' => $origItem->basis_quantity,
                        'cost_amount' => $exactCost->toDecimal(),
                        'source_balance_id' => $revSourceBalance->id,
                        'target_balance_id' => $revTargetBalance->id,
                        'created_at' => $now,
                    ]);

                    // Ledger: CONVERT_OUT on original target
                    InventoryTransaction::query()->create([
                        'warehouse_id' => $warehouseId,
                        'product_variant_id' => $origItem->product_variant_id,
                        'inventory_batch_id' => $origItem->inventory_batch_id,
                        'inventory_batch_balance_id' => $revSourceBalance->id,
                        'product_variant_unit_id' => $origItem->target_variant_unit_id,
                        'conversion_factor' => $origItem->target_conversion_factor,
                        'type' => InventoryTransactionType::CONVERT_OUT,
                        'on_hand_change' => -$origItem->target_quantity,
                        'reserved_change' => 0,
                        'basis_quantity_change' => -$origItem->basis_quantity,
                        'cost_change' => $exactCost->multiply(-1)->toDecimal(),
                        'on_hand_after' => $revSourceBalance->on_hand_quantity,
                        'reserved_after' => $revSourceBalance->reserved_quantity,
                        'total_cost_after' => $revSourceBalance->total_cost,
                        'source_type' => 'STOCK_CONVERSION',
                        'source_id' => $reversal->id,
                        'source_line_id' => $revItem->id,
                        'actor_type' => AuditLogger::ACTOR_ADMIN,
                        'actor_id' => $actorAdminId,
                        'reason' => $trimmedReason,
                        'occurred_at' => $now,
                        'created_at' => $now,
                    ]);

                    // Ledger: CONVERT_IN on original source
                    InventoryTransaction::query()->create([
                        'warehouse_id' => $warehouseId,
                        'product_variant_id' => $origItem->product_variant_id,
                        'inventory_batch_id' => $origItem->inventory_batch_id,
                        'inventory_batch_balance_id' => $revTargetBalance->id,
                        'product_variant_unit_id' => $origItem->source_variant_unit_id,
                        'conversion_factor' => $origItem->source_conversion_factor,
                        'type' => InventoryTransactionType::CONVERT_IN,
                        'on_hand_change' => $origItem->source_quantity,
                        'reserved_change' => 0,
                        'basis_quantity_change' => $origItem->basis_quantity,
                        'cost_change' => $exactCost->toDecimal(),
                        'on_hand_after' => $revTargetBalance->on_hand_quantity,
                        'reserved_after' => $revTargetBalance->reserved_quantity,
                        'total_cost_after' => $revTargetBalance->total_cost,
                        'source_type' => 'STOCK_CONVERSION',
                        'source_id' => $reversal->id,
                        'source_line_id' => $revItem->id,
                        'actor_type' => AuditLogger::ACTOR_ADMIN,
                        'actor_id' => $actorAdminId,
                        'reason' => $trimmedReason,
                        'occurred_at' => $now,
                        'created_at' => $now,
                    ]);
                }

                $this->audit->record(
                    module: 'Inventory',
                    action: 'stock_conversion.reversed',
                    auditableType: 'STOCK_CONVERSION',
                    auditableId: $reversal->id,
                    new: [
                        'code' => $reversal->code,
                        'reverses_conversion_id' => $original->id,
                        'reverses_code' => $original->code,
                        'total_cost_moved' => Money::fromDecimal($original->total_cost_moved)->amount(),
                    ],
                    reason: $trimmedReason,
                    actor: ['type' => AuditLogger::ACTOR_ADMIN, 'id' => $actorAdminId, 'name' => $actorName],
                );

                $wasCreated = true;

                return $reversal;
            });
        } catch (QueryException $e) {
            if ($normalizedKey !== null && $this->isDuplicateKeyError($e)) {
                $winner = StockConversion::query()->where('idempotency_key', $normalizedKey)->first();
                if ($winner !== null) {
                    return $this->findConversionOrFail($winner->id);
                }
            }

            throw $e;
        }

        if ($wasCreated) {
            Event::dispatch(new StockConverted($reversal->id, $reversal->code, isReversal: true));
            if ($touchedUnitIds !== []) {
                Event::dispatch(new StockLevelChanged($touchedUnitIds));
            }
        }

        return $this->findConversionOrFail($reversal->id);
    }

    private function findConversionOrFail(int $conversionId): StockConversionData
    {
        $dto = $this->findConversion($conversionId);
        if ($dto === null) {
            throw new BusinessException("Không tìm thấy phiếu chuyển đổi #{$conversionId}.", 'inventory.conversion_not_found', status: 404);
        }

        return $dto;
    }

    /**
     * @param  list<int>  $unitIds
     * @return array<int, array{id: int, variant_id: int, conversion_factor: int, is_active: bool, unit_name: string}>
     */
    private function loadUnitMetadata(array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        $rows = $this->db->table('product_variant_units as pvu')
            ->join('units as u', 'u.id', '=', 'pvu.unit_id')
            ->whereIn('pvu.id', $unitIds)
            ->select([
                'pvu.id',
                'pvu.product_variant_id',
                'pvu.conversion_factor',
                'pvu.is_active',
                'u.name as unit_name',
            ])
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $id = (int) $row->id;
            $map[$id] = [
                'id' => $id,
                'variant_id' => (int) $row->product_variant_id,
                'conversion_factor' => (int) $row->conversion_factor,
                'is_active' => (bool) $row->is_active,
                'unit_name' => (string) $row->unit_name,
            ];
        }

        return $map;
    }

    /**
     * @param  list<StockConversion>  $models
     * @return list<StockConversionData>
     */
    private function mapConversions(array $models, bool $includeCanReverse): array
    {
        if ($models === []) {
            return [];
        }

        $adminIds = [];
        $variantIds = [];
        foreach ($models as $model) {
            $adminIds[] = $model->created_by_admin_id;
            foreach ($model->items as $item) {
                $variantIds[] = $item->product_variant_id;
            }
        }

        /** @var array<int, string> $adminNames */
        $adminNames = $this->db->table('admins')
            ->whereIn('id', array_values(array_unique($adminIds)))
            ->pluck('name', 'id')
            ->map(static fn ($name): string => (string) $name)
            ->all();

        /** @var array<int, array{product_name: string, variant_name: ?string}> $variantNames */
        $variantNames = [];
        if ($variantIds !== []) {
            $vRows = $this->db->table('product_variants as pv')
                ->join('products as p', 'p.id', '=', 'pv.product_id')
                ->whereIn('pv.id', array_values(array_unique($variantIds)))
                ->select(['pv.id', 'p.name as product_name', 'pv.name as variant_name'])
                ->get();

            foreach ($vRows as $row) {
                $variantNames[(int) $row->id] = [
                    'product_name' => (string) $row->product_name,
                    'variant_name' => $row->variant_name !== null ? (string) $row->variant_name : null,
                ];
            }
        }

        $result = [];
        foreach ($models as $model) {
            $items = [];
            foreach ($model->items as $item) {
                $vMeta = $variantNames[$item->product_variant_id] ?? null;
                $items[] = new StockConversionItemData(
                    id: $item->id,
                    lineNo: $item->line_no,
                    productVariantId: $item->product_variant_id,
                    inventoryBatchId: $item->inventory_batch_id,
                    batchCode: $item->batch->batch_code,
                    expiresOn: $item->batch->expires_on?->toDateString(),
                    sourceVariantUnitId: $item->source_variant_unit_id,
                    sourceUnitName: $item->source_unit_name,
                    sourceConversionFactor: $item->source_conversion_factor,
                    sourceQuantity: $item->source_quantity,
                    targetVariantUnitId: $item->target_variant_unit_id,
                    targetUnitName: $item->target_unit_name,
                    targetConversionFactor: $item->target_conversion_factor,
                    targetQuantity: $item->target_quantity,
                    basisQuantity: $item->basis_quantity,
                    costAmount: $item->cost_amount,
                    sourceBalanceId: $item->source_balance_id,
                    targetBalanceId: $item->target_balance_id,
                    productName: $vMeta['product_name'] ?? null,
                    variantName: $vMeta['variant_name'] ?? null,
                );
            }

            $canReverse = $includeCanReverse && $this->isReversible($model);

            $result[] = new StockConversionData(
                id: $model->id,
                code: $model->code,
                warehouseId: $model->warehouse_id,
                reason: $model->reason,
                note: $model->note,
                orderId: $model->order_id,
                reversesConversionId: $model->reverses_conversion_id,
                reversesConversionCode: $model->reversesConversion?->code,
                reversedByConversionId: $model->reversedByConversion?->id,
                reversedByConversionCode: $model->reversedByConversion?->code,
                idempotencyKey: $model->idempotency_key,
                totalCostMoved: $model->total_cost_moved,
                createdByAdminId: $model->created_by_admin_id,
                createdByAdminName: $adminNames[$model->created_by_admin_id] ?? null,
                convertedAt: $this->time->formatDateTime($model->converted_at),
                items: $items,
                canReverse: $canReverse,
            );
        }

        return $result;
    }

    private function isReversible(StockConversion $conversion): bool
    {
        if ($conversion->reverses_conversion_id !== null || $conversion->reversedByConversion !== null) {
            return false;
        }

        foreach ($conversion->items as $item) {
            $origConvertInTx = InventoryTransaction::query()
                ->where('source_type', 'STOCK_CONVERSION')
                ->where('source_id', $conversion->id)
                ->where('source_line_id', $item->id)
                ->where('type', InventoryTransactionType::CONVERT_IN->value)
                ->orderByDesc('id')
                ->first();

            if ($origConvertInTx === null) {
                return false;
            }

            $hasSubsequent = InventoryTransaction::query()
                ->where('inventory_batch_balance_id', $item->target_balance_id)
                ->where('id', '>', $origConvertInTx->id)
                ->exists();

            if ($hasSubsequent) {
                return false;
            }

            $targetBalance = InventoryBatchBalance::query()->find($item->target_balance_id);
            if ($targetBalance === null || $targetBalance->availableQuantity() < $item->target_quantity) {
                return false;
            }
        }

        return $conversion->items->isNotEmpty();
    }

    private function normalizeIdempotencyKey(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }

        $trimmed = trim($key);
        if ($trimmed === '') {
            return null;
        }

        return strlen($trimmed) <= 64 ? $trimmed : hash('sha256', $trimmed);
    }

    private function isDuplicateKeyError(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? '');
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return $sqlState === '23000' && $driverCode === 1062;
    }
}
