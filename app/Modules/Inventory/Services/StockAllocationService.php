<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Contracts\StockAllocator;
use App\Modules\Inventory\Contracts\WarehouseDirectory;
use App\Modules\Inventory\DTOs\ReservationPieceData;
use App\Modules\Inventory\Enums\BatchStatus;
use App\Modules\Inventory\Enums\InventoryTransactionType;
use App\Modules\Inventory\Enums\ReservationStatus;
use App\Modules\Inventory\Events\StockLevelChanged;
use App\Modules\Inventory\Models\InventoryBatchBalance;
use App\Modules\Inventory\Models\InventoryReservation;
use App\Modules\Inventory\Models\InventoryStock;
use App\Modules\Inventory\Models\InventoryTransaction;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Event;

final class StockAllocationService implements StockAllocator
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly WarehouseDirectory $warehouses,
        private readonly BusinessTime $time,
    ) {}

    /**
     * @param  list<array{variant_unit_id: int, quantity: int, reference_line_id?: int|null}>  $lines
     * @return list<ReservationPieceData>
     */
    public function reserve(
        string $referenceType,
        int $referenceId,
        array $lines,
        ?string $idempotencyKey = null,
        ?int $actorAdminId = null,
    ): array {
        if ($lines === []) {
            throw new BusinessException('Danh sách giữ hàng không được rỗng.', 'inventory.empty_allocation');
        }

        $warehouseId = $this->warehouses->defaultWarehouseId();
        $touchedUnits = [];

        $pieces = $this->db->transaction(function () use (
            $referenceType,
            $referenceId,
            $lines,
            $idempotencyKey,
            $actorAdminId,
            $warehouseId,
            &$touchedUnits,
        ): array {
            if ($idempotencyKey !== null) {
                $existingByKey = InventoryReservation::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->get();
                if ($existingByKey->isNotEmpty()) {
                    return $existingByKey->map(fn (InventoryReservation $r): ReservationPieceData => new ReservationPieceData(
                        reservationId: $r->id,
                        variantUnitId: $r->product_variant_unit_id,
                        batchId: $r->inventory_batch_id,
                        balanceId: $r->inventory_batch_balance_id,
                        quantity: $r->quantity,
                    ))->values()->all();
                }
            }

            $alreadyActive = InventoryReservation::query()
                ->where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->where('status', ReservationStatus::ACTIVE->value)
                ->exists();

            if ($alreadyActive) {
                throw new BusinessException('Chứng từ này đã được giữ hàng trước đó.', 'inventory.duplicate_reservation');
            }

            $lockedStocks = $this->lockStocksForLines($warehouseId, $lines);
            $touchedUnits = array_keys($lockedStocks);
            $now = $this->time->now();
            $today = $this->time->businessDate($now);
            $result = [];

            foreach ($lines as $index => $line) {
                $unitId = (int) $line['variant_unit_id'];
                $needed = (int) $line['quantity'];
                if ($needed < 1) {
                    throw new BusinessException('Số lượng giữ hàng phải lớn hơn 0.', 'inventory.invalid_quantity');
                }

                $candidates = $this->selectFefoCandidateBalances($warehouseId, $unitId, $today);
                $totalAvailable = $candidates->sum(fn (InventoryBatchBalance $b): int => $b->availableQuantity());

                if ($totalAvailable < $needed) {
                    $this->throwInsufficientStock($warehouseId, $unitId, $needed, $totalAvailable, $today);
                }

                $remaining = $needed;
                foreach ($candidates as $balance) {
                    if ($remaining === 0) {
                        break;
                    }

                    $avail = $balance->availableQuantity();
                    if ($avail <= 0) {
                        continue;
                    }

                    $take = min($avail, $remaining);
                    $remaining -= $take;

                    $balance->reserved_quantity += $take;
                    $balance->save();

                    $stock = $lockedStocks[$unitId];
                    $stock->reserved_quantity += $take;
                    $stock->save();

                    $reservation = InventoryReservation::query()->create([
                        'reference_type' => $referenceType,
                        'reference_id' => $referenceId,
                        'reference_line_id' => isset($line['reference_line_id']) ? (int) $line['reference_line_id'] : null,
                        'idempotency_key' => $idempotencyKey !== null && $index === 0 && count($result) === 0 ? $idempotencyKey : null,
                        'product_variant_id' => $balance->product_variant_id,
                        'product_variant_unit_id' => $unitId,
                        'inventory_batch_id' => $balance->inventory_batch_id,
                        'inventory_batch_balance_id' => $balance->id,
                        'quantity' => $take,
                        'status' => ReservationStatus::ACTIVE,
                    ]);

                    InventoryTransaction::query()->create([
                        'warehouse_id' => $warehouseId,
                        'product_variant_id' => $balance->product_variant_id,
                        'inventory_batch_id' => $balance->inventory_batch_id,
                        'inventory_batch_balance_id' => $balance->id,
                        'product_variant_unit_id' => $unitId,
                        'conversion_factor' => $balance->conversion_factor,
                        'type' => InventoryTransactionType::RESERVE,
                        'on_hand_change' => 0,
                        'reserved_change' => $take,
                        'basis_quantity_change' => 0,
                        'cost_change' => '0.00',
                        'on_hand_after' => $balance->on_hand_quantity,
                        'reserved_after' => $balance->reserved_quantity,
                        'total_cost_after' => $balance->total_cost,
                        'source_type' => $referenceType,
                        'source_id' => $referenceId,
                        'source_line_id' => $reservation->id,
                        'actor_type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                        'actor_id' => $actorAdminId,
                        'reason' => "Giữ hàng cho {$referenceType} #{$referenceId}",
                        'occurred_at' => $now,
                        'created_at' => $now,
                    ]);

                    $result[] = new ReservationPieceData(
                        reservationId: $reservation->id,
                        variantUnitId: $unitId,
                        batchId: $balance->inventory_batch_id,
                        balanceId: $balance->id,
                        quantity: $take,
                    );
                }
            }

            return $result;
        });

        if ($touchedUnits !== []) {
            Event::dispatch(new StockLevelChanged($touchedUnits));
        }

        return $pieces;
    }

    public function release(
        string $referenceType,
        int $referenceId,
        ?string $reason = null,
        ?int $actorAdminId = null,
    ): void {
        $warehouseId = $this->warehouses->defaultWarehouseId();
        $touchedUnits = [];

        $this->db->transaction(function () use (
            $referenceType,
            $referenceId,
            $reason,
            $actorAdminId,
            $warehouseId,
            &$touchedUnits,
        ): void {
            // Lock order is stock row -> reservations -> balances everywhere (reserve() takes the
            // stock rows first as well). Locking the reservations first and the stock second made
            // a release/issue deadlock with any other order touching the same unit.
            $unitIds = $this->activeReservationUnitIds($referenceType, $referenceId);
            if ($unitIds === []) {
                return;
            }

            $lockedStocks = $this->lockStocksByUnitIds($warehouseId, $unitIds);
            $reservations = $this->lockActiveReservations($referenceType, $referenceId);

            if ($reservations->isEmpty()) {
                return;
            }

            $touchedUnits = $unitIds;
            $now = $this->time->now();

            foreach ($reservations as $reservation) {
                $balance = InventoryBatchBalance::query()
                    ->where('id', $reservation->inventory_batch_balance_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $balance->reserved_quantity -= $reservation->quantity;
                $balance->save();

                $stock = $lockedStocks[$reservation->product_variant_unit_id];
                $stock->reserved_quantity -= $reservation->quantity;
                $stock->save();

                $reservation->status = ReservationStatus::RELEASED;
                $reservation->released_at = $now;
                $reservation->save();

                InventoryTransaction::query()->create([
                    'warehouse_id' => $warehouseId,
                    'product_variant_id' => $balance->product_variant_id,
                    'inventory_batch_id' => $balance->inventory_batch_id,
                    'inventory_batch_balance_id' => $balance->id,
                    'product_variant_unit_id' => $balance->product_variant_unit_id,
                    'conversion_factor' => $balance->conversion_factor,
                    'type' => InventoryTransactionType::RELEASE,
                    'on_hand_change' => 0,
                    'reserved_change' => -$reservation->quantity,
                    'basis_quantity_change' => 0,
                    'cost_change' => '0.00',
                    'on_hand_after' => $balance->on_hand_quantity,
                    'reserved_after' => $balance->reserved_quantity,
                    'total_cost_after' => $balance->total_cost,
                    'source_type' => $referenceType,
                    'source_id' => $referenceId,
                    'source_line_id' => $reservation->id,
                    'actor_type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                    'actor_id' => $actorAdminId,
                    'reason' => $reason ?? "Nhả giữ hàng {$referenceType} #{$referenceId}",
                    'occurred_at' => $now,
                    'created_at' => $now,
                ]);
            }
        });

        if ($touchedUnits !== []) {
            Event::dispatch(new StockLevelChanged($touchedUnits));
        }
    }

    /**
     * @return list<ReservationPieceData>
     */
    public function issueReserved(
        string $referenceType,
        int $referenceId,
        ?int $actorAdminId = null,
    ): array {
        $warehouseId = $this->warehouses->defaultWarehouseId();
        $touchedUnits = [];

        $pieces = $this->db->transaction(function () use (
            $referenceType,
            $referenceId,
            $actorAdminId,
            $warehouseId,
            &$touchedUnits,
        ): array {
            // stock row -> reservations -> balances (see release())
            $unitIds = $this->activeReservationUnitIds($referenceType, $referenceId);
            if ($unitIds === []) {
                throw new BusinessException('Không tìm thấy giữ hàng đang hoạt động để xuất kho.', 'inventory.no_active_reservation');
            }

            $lockedStocks = $this->lockStocksByUnitIds($warehouseId, $unitIds);
            $reservations = $this->lockActiveReservations($referenceType, $referenceId);

            if ($reservations->isEmpty()) {
                throw new BusinessException('Không tìm thấy giữ hàng đang hoạt động để xuất kho.', 'inventory.no_active_reservation');
            }

            $touchedUnits = $unitIds;
            $now = $this->time->now();
            $today = $this->time->businessDate($now);
            $result = [];

            foreach ($reservations as $reservation) {
                $balance = InventoryBatchBalance::query()
                    ->with('batch')
                    ->where('id', $reservation->inventory_batch_balance_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($balance->batch->status !== BatchStatus::ACTIVE) {
                    throw new BusinessException("Lô {$balance->batch->batch_code} đang bị khóa.", 'inventory.batch_blocked');
                }

                if ($balance->batch->expires_on !== null && $balance->batch->expires_on->toDateString() < $today) {
                    throw new BusinessException("Lô {$balance->batch->batch_code} đã hết hạn.", 'inventory.batch_expired');
                }

                $costTaken = $this->takeProportionalCost($balance, $reservation->quantity);
                $newBalanceCost = Money::fromDecimal($balance->total_cost)->subtract($costTaken);

                $balance->on_hand_quantity -= $reservation->quantity;
                $balance->reserved_quantity -= $reservation->quantity;
                $balance->total_cost = $newBalanceCost->toDecimal();
                $balance->save();

                $stock = $lockedStocks[$reservation->product_variant_unit_id];
                $stock->on_hand_quantity -= $reservation->quantity;
                $stock->reserved_quantity -= $reservation->quantity;
                $stockTotalCost = Money::fromDecimal($stock->total_cost)->subtract($costTaken);
                $stock->total_cost = $stockTotalCost->toDecimal();
                $stock->average_unit_cost = $stock->on_hand_quantity > 0
                    ? bcdiv((string) $stockTotalCost->amount(), (string) $stock->on_hand_quantity, 4)
                    : null;
                $stock->save();

                $reservation->status = ReservationStatus::CONSUMED;
                $reservation->consumed_at = $now;
                $reservation->save();

                InventoryTransaction::query()->create([
                    'warehouse_id' => $warehouseId,
                    'product_variant_id' => $balance->product_variant_id,
                    'inventory_batch_id' => $balance->inventory_batch_id,
                    'inventory_batch_balance_id' => $balance->id,
                    'product_variant_unit_id' => $balance->product_variant_unit_id,
                    'conversion_factor' => $balance->conversion_factor,
                    'type' => InventoryTransactionType::SALE_ISSUE,
                    'on_hand_change' => -$reservation->quantity,
                    'reserved_change' => -$reservation->quantity,
                    'basis_quantity_change' => -($reservation->quantity * $balance->conversion_factor),
                    'cost_change' => $costTaken->multiply(-1)->toDecimal(),
                    'on_hand_after' => $balance->on_hand_quantity,
                    'reserved_after' => $balance->reserved_quantity,
                    'total_cost_after' => $balance->total_cost,
                    'source_type' => $referenceType,
                    'source_id' => $referenceId,
                    'source_line_id' => $reservation->id,
                    'actor_type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                    'actor_id' => $actorAdminId,
                    'reason' => "Xuất kho từ giữ hàng {$referenceType} #{$referenceId}",
                    'occurred_at' => $now,
                    'created_at' => $now,
                ]);

                $result[] = new ReservationPieceData(
                    reservationId: $reservation->id,
                    variantUnitId: $balance->product_variant_unit_id,
                    batchId: $balance->inventory_batch_id,
                    balanceId: $balance->id,
                    quantity: $reservation->quantity,
                    costAmount: $costTaken,
                );
            }

            return $result;
        });

        if ($touchedUnits !== []) {
            Event::dispatch(new StockLevelChanged($touchedUnits));
        }

        return $pieces;
    }

    /**
     * @param  list<array{variant_unit_id: int, quantity: int, reference_line_id?: int|null}>  $lines
     * @return list<ReservationPieceData>
     */
    public function allocateAndIssue(
        string $referenceType,
        int $referenceId,
        array $lines,
        ?int $actorAdminId = null,
    ): array {
        if ($lines === []) {
            throw new BusinessException('Danh sách xuất kho không được rỗng.', 'inventory.empty_allocation');
        }

        $warehouseId = $this->warehouses->defaultWarehouseId();
        $touchedUnits = [];

        $pieces = $this->db->transaction(function () use (
            $referenceType,
            $referenceId,
            $lines,
            $actorAdminId,
            $warehouseId,
            &$touchedUnits,
        ): array {
            $lockedStocks = $this->lockStocksForLines($warehouseId, $lines);
            $touchedUnits = array_keys($lockedStocks);
            $now = $this->time->now();
            $today = $this->time->businessDate($now);
            $result = [];

            foreach ($lines as $line) {
                $unitId = (int) $line['variant_unit_id'];
                $needed = (int) $line['quantity'];
                if ($needed < 1) {
                    throw new BusinessException('Số lượng xuất kho phải lớn hơn 0.', 'inventory.invalid_quantity');
                }

                $candidates = $this->selectFefoCandidateBalances($warehouseId, $unitId, $today);
                $totalAvailable = $candidates->sum(fn (InventoryBatchBalance $b): int => $b->availableQuantity());

                if ($totalAvailable < $needed) {
                    $this->throwInsufficientStock($warehouseId, $unitId, $needed, $totalAvailable, $today);
                }

                $remaining = $needed;
                foreach ($candidates as $balance) {
                    if ($remaining === 0) {
                        break;
                    }

                    $avail = $balance->availableQuantity();
                    if ($avail <= 0) {
                        continue;
                    }

                    $take = min($avail, $remaining);
                    $remaining -= $take;

                    $costTaken = $this->takeProportionalCost($balance, $take);
                    $newBalanceCost = Money::fromDecimal($balance->total_cost)->subtract($costTaken);

                    $balance->on_hand_quantity -= $take;
                    $balance->total_cost = $newBalanceCost->toDecimal();
                    $balance->save();

                    $stock = $lockedStocks[$unitId];
                    $stock->on_hand_quantity -= $take;
                    $stockTotalCost = Money::fromDecimal($stock->total_cost)->subtract($costTaken);
                    $stock->total_cost = $stockTotalCost->toDecimal();
                    $stock->average_unit_cost = $stock->on_hand_quantity > 0
                        ? bcdiv((string) $stockTotalCost->amount(), (string) $stock->on_hand_quantity, 4)
                        : null;
                    $stock->save();

                    InventoryTransaction::query()->create([
                        'warehouse_id' => $warehouseId,
                        'product_variant_id' => $balance->product_variant_id,
                        'inventory_batch_id' => $balance->inventory_batch_id,
                        'inventory_batch_balance_id' => $balance->id,
                        'product_variant_unit_id' => $unitId,
                        'conversion_factor' => $balance->conversion_factor,
                        'type' => InventoryTransactionType::SALE_ISSUE,
                        'on_hand_change' => -$take,
                        'reserved_change' => 0,
                        'basis_quantity_change' => -($take * $balance->conversion_factor),
                        'cost_change' => $costTaken->multiply(-1)->toDecimal(),
                        'on_hand_after' => $balance->on_hand_quantity,
                        'reserved_after' => $balance->reserved_quantity,
                        'total_cost_after' => $balance->total_cost,
                        'source_type' => $referenceType,
                        'source_id' => $referenceId,
                        'source_line_id' => isset($line['reference_line_id']) ? (int) $line['reference_line_id'] : null,
                        'actor_type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                        'actor_id' => $actorAdminId,
                        'reason' => "Xuất kho {$referenceType} #{$referenceId}",
                        'occurred_at' => $now,
                        'created_at' => $now,
                    ]);

                    $result[] = new ReservationPieceData(
                        reservationId: 0,
                        variantUnitId: $unitId,
                        batchId: $balance->inventory_batch_id,
                        balanceId: $balance->id,
                        quantity: $take,
                        costAmount: $costTaken,
                    );
                }
            }

            return $result;
        });

        if ($touchedUnits !== []) {
            Event::dispatch(new StockLevelChanged($touchedUnits));
        }

        return $pieces;
    }

    public function returnToStock(
        int $balanceId,
        int $quantity,
        int $costAmount,
        string $referenceType,
        int $referenceId,
        ?string $reason = null,
        ?int $actorAdminId = null,
    ): void {
        if ($quantity < 1 || $costAmount < 0) {
            throw new BusinessException('Số lượng hoặc giá vốn nhập trả không hợp lệ.', 'inventory.invalid_return');
        }

        $warehouseId = $this->warehouses->defaultWarehouseId();
        $touchedUnitId = 0;

        $this->db->transaction(function () use (
            $balanceId,
            $quantity,
            $costAmount,
            $referenceType,
            $referenceId,
            $reason,
            $actorAdminId,
            $warehouseId,
            &$touchedUnitId,
        ): void {
            // stock row first, then the balance: the same order as every sale and receipt
            $unitId = (int) InventoryBatchBalance::query()->findOrFail($balanceId)->product_variant_unit_id;
            $stock = InventoryStock::query()
                ->where('warehouse_id', $warehouseId)
                ->where('product_variant_unit_id', $unitId)
                ->lockForUpdate()
                ->firstOrFail();
            $balance = InventoryBatchBalance::query()->lockForUpdate()->findOrFail($balanceId);
            $touchedUnitId = $balance->product_variant_unit_id;

            $costMoney = Money::of($costAmount);
            $now = $this->time->now();

            $balance->on_hand_quantity += $quantity;
            $balance->total_cost = Money::fromDecimal($balance->total_cost)->add($costMoney)->toDecimal();
            $balance->save();

            $stock->on_hand_quantity += $quantity;
            $stockTotal = Money::fromDecimal($stock->total_cost)->add($costMoney);
            $stock->total_cost = $stockTotal->toDecimal();
            $stock->average_unit_cost = $stock->on_hand_quantity > 0
                ? bcdiv((string) $stockTotal->amount(), (string) $stock->on_hand_quantity, 4)
                : null;
            $stock->save();

            InventoryTransaction::query()->create([
                'warehouse_id' => $warehouseId,
                'product_variant_id' => $balance->product_variant_id,
                'inventory_batch_id' => $balance->inventory_batch_id,
                'inventory_batch_balance_id' => $balance->id,
                'product_variant_unit_id' => $balance->product_variant_unit_id,
                'conversion_factor' => $balance->conversion_factor,
                'type' => InventoryTransactionType::RETURN_IN,
                'on_hand_change' => $quantity,
                'reserved_change' => 0,
                'basis_quantity_change' => $quantity * $balance->conversion_factor,
                'cost_change' => $costMoney->toDecimal(),
                'on_hand_after' => $balance->on_hand_quantity,
                'reserved_after' => $balance->reserved_quantity,
                'total_cost_after' => $balance->total_cost,
                'source_type' => $referenceType,
                'source_id' => $referenceId,
                'actor_type' => $actorAdminId !== null ? AuditLogger::ACTOR_ADMIN : AuditLogger::ACTOR_SYSTEM,
                'actor_id' => $actorAdminId,
                'reason' => $reason ?? "Nhập trả hàng {$referenceType} #{$referenceId}",
                'occurred_at' => $now,
                'created_at' => $now,
            ]);
        });

        Event::dispatch(new StockLevelChanged([$touchedUnitId]));
    }

    /**
     * Units of a document's active reservations, read without locks so the stock rows can be
     * locked before the reservations.
     *
     * @return list<int>
     */
    private function activeReservationUnitIds(string $referenceType, int $referenceId): array
    {
        return InventoryReservation::query()
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->where('status', ReservationStatus::ACTIVE->value)
            ->pluck('product_variant_unit_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, InventoryReservation>
     */
    private function lockActiveReservations(string $referenceType, int $referenceId): Collection
    {
        return InventoryReservation::query()
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->where('status', ReservationStatus::ACTIVE->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  list<array{variant_unit_id: int, quantity: int, reference_line_id?: int|null}>  $lines
     * @return array<int, InventoryStock>
     */
    private function lockStocksForLines(int $warehouseId, array $lines): array
    {
        /** @var array<int, int> $neededByUnit */
        $neededByUnit = [];
        foreach ($lines as $l) {
            $uid = (int) $l['variant_unit_id'];
            $neededByUnit[$uid] = ($neededByUnit[$uid] ?? 0) + max(1, (int) $l['quantity']);
        }
        $unitIds = array_keys($neededByUnit);
        sort($unitIds);

        return $this->lockStocksByUnitIds($warehouseId, $unitIds, $neededByUnit);
    }

    /**
     * @param  list<int>  $unitIds
     * @param  array<int, int>  $neededByUnit
     * @return array<int, InventoryStock>
     */
    private function lockStocksByUnitIds(int $warehouseId, array $unitIds, array $neededByUnit = []): array
    {
        $locked = [];
        foreach ($unitIds as $unitId) {
            $stock = InventoryStock::query()
                ->where('warehouse_id', $warehouseId)
                ->where('product_variant_unit_id', $unitId)
                ->lockForUpdate()
                ->first();

            if ($stock === null) {
                $this->throwInsufficientStock(
                    warehouseId: $warehouseId,
                    unitId: $unitId,
                    needed: $neededByUnit[$unitId] ?? 1,
                    available: 0,
                    today: $this->time->businessDate(),
                );
            }

            $locked[$unitId] = $stock;
        }

        return $locked;
    }

    private function throwInsufficientStock(int $warehouseId, int $unitId, int $needed, int $available, string $today): never
    {
        $meta = $this->db->table('product_variant_units as pvu')
            ->join('units as u', 'u.id', '=', 'pvu.unit_id')
            ->join('product_variants as pv', 'pv.id', '=', 'pvu.product_variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->where('pvu.id', $unitId)
            ->select([
                'pvu.product_variant_id as variant_id',
                'pvu.conversion_factor',
                'u.name as unit_name',
                'p.name as product_name',
                'p.min_shelf_life_days',
            ])
            ->first();

        $unitLabel = $meta !== null ? (string) $meta->unit_name : "#{$unitId}";
        $alternatives = [];
        $altParts = [];

        if ($meta !== null) {
            $variantId = (int) $meta->variant_id;
            $minShelfLifeDays = (int) ($meta->min_shelf_life_days ?? 0);
            $minExpiryDate = $minShelfLifeDays > 0
                ? CarbonImmutable::parse($today)->addDays($minShelfLifeDays)->toDateString()
                : $today;

            $altRows = $this->db->table('inventory_batch_balances as b')
                ->join('inventory_batches as ib', 'ib.id', '=', 'b.inventory_batch_id')
                ->join('product_variant_units as pvu', 'pvu.id', '=', 'b.product_variant_unit_id')
                ->join('units as u', 'u.id', '=', 'pvu.unit_id')
                ->where('b.warehouse_id', $warehouseId)
                ->where('b.product_variant_id', $variantId)
                ->where('b.product_variant_unit_id', '<>', $unitId)
                ->whereColumn('b.on_hand_quantity', '>', 'b.reserved_quantity')
                ->where('ib.status', BatchStatus::ACTIVE->value)
                ->where(function ($q) use ($minExpiryDate): void {
                    $q->whereNull('ib.expires_on')
                        ->orWhere('ib.expires_on', '>=', $minExpiryDate);
                })
                ->groupBy('b.product_variant_unit_id', 'u.name', 'pvu.conversion_factor')
                ->orderByDesc('pvu.conversion_factor')
                ->orderBy('b.product_variant_unit_id')
                ->selectRaw('b.product_variant_unit_id as unit_id, u.name as unit_name, pvu.conversion_factor, SUM(b.on_hand_quantity - b.reserved_quantity) as sellable_qty')
                ->get();

            foreach ($altRows as $alt) {
                $qty = max(0, (int) $alt->sellable_qty);
                if ($qty <= 0) {
                    continue;
                }
                $alternatives[] = [
                    'variant_unit_id' => (int) $alt->unit_id,
                    'unit_name' => (string) $alt->unit_name,
                    'conversion_factor' => (int) $alt->conversion_factor,
                    'sellable_quantity' => $qty,
                ];
                $altParts[] = "{$qty} {$alt->unit_name}";
            }
        }

        $message = "Không đủ tồn kho khả dụng cho đơn vị {$unitLabel} (cần {$needed}, còn {$available}).";
        if ($altParts !== []) {
            $message .= ' Cùng sản phẩm ở đơn vị khác: '.implode(', ', $altParts).'.';
        }

        throw new BusinessException(
            message: $message,
            errorCode: 'inventory.insufficient_stock',
            context: [
                'variant_unit_id' => $unitId,
                'variant_id' => $meta !== null ? (int) $meta->variant_id : null,
                'product_name' => $meta !== null ? (string) $meta->product_name : null,
                'unit_name' => $unitLabel,
                'needed_quantity' => $needed,
                'available_quantity' => $available,
                'alternative_units' => $alternatives,
            ],
        );
    }

    /**
     * Select candidate balances in FEFO order:
     * 1) Active batches only, not expired (`expires_on IS NULL OR expires_on >= $today`).
     * 2) Earliest valid `expires_on` first; batches without expiry fall back after dated ones.
     * 3) Ties broken by earliest `received_at`, then `batch.id`.
     *
     * @return Collection<int, InventoryBatchBalance>
     */
    private function selectFefoCandidateBalances(int $warehouseId, int $unitId, string $today): Collection
    {
        // Read min_shelf_life_days WITHOUT locking products/product_variants so FOR UPDATE below
        // locks only inventory_batch_balances / inventory_batches (prevents FK lock-order deadlocks).
        $minShelfLifeDays = (int) ($this->db->table('product_variant_units')
            ->join('product_variants', 'product_variant_units.product_variant_id', '=', 'product_variants.id')
            ->join('products', 'product_variants.product_id', '=', 'products.id')
            ->where('product_variant_units.id', $unitId)
            ->value('products.min_shelf_life_days') ?? 0);

        $minExpiryDate = $minShelfLifeDays > 0
            ? CarbonImmutable::parse($today)->addDays($minShelfLifeDays)->toDateString()
            : $today;

        return InventoryBatchBalance::query()
            ->join('inventory_batches', 'inventory_batch_balances.inventory_batch_id', '=', 'inventory_batches.id')
            ->where('inventory_batch_balances.warehouse_id', $warehouseId)
            ->where('inventory_batch_balances.product_variant_unit_id', $unitId)
            ->whereColumn('inventory_batch_balances.on_hand_quantity', '>', 'inventory_batch_balances.reserved_quantity')
            ->where('inventory_batches.status', BatchStatus::ACTIVE->value)
            ->where(function ($q) use ($minExpiryDate): void {
                $q->whereNull('inventory_batches.expires_on')
                    ->orWhere('inventory_batches.expires_on', '>=', $minExpiryDate);
            })
            ->orderByRaw('CASE WHEN inventory_batches.expires_on IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('inventory_batches.expires_on')
            ->orderBy('inventory_batches.received_at')
            ->orderBy('inventory_batches.id')
            ->select('inventory_batch_balances.*')
            ->lockForUpdate()
            ->get();
    }

    private function takeProportionalCost(InventoryBatchBalance $balance, int $quantity): Money
    {
        $balanceCost = Money::fromDecimal($balance->total_cost);
        if ($quantity >= $balance->on_hand_quantity) {
            return $balanceCost;
        }

        return $balanceCost->ratio($quantity, $balance->on_hand_quantity);
    }
}
