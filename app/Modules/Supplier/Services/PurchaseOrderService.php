<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Services;

use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Supplier\Contracts\PurchaseOrderPort;
use App\Modules\Supplier\DTOs\PurchaseOrderData;
use App\Modules\Supplier\DTOs\PurchaseOrderItemData;
use App\Modules\Supplier\Enums\PurchaseOrderStatus;
use App\Modules\Supplier\Events\PurchaseOrderPlaced;
use App\Modules\Supplier\Events\PurchaseOrderReceived;
use App\Modules\Supplier\Models\PurchaseOrder;
use App\Modules\Supplier\Models\PurchaseOrderItem;
use App\Modules\Supplier\Models\Supplier;
use App\Shared\Audit\AuditLogger;
use App\Shared\Exceptions\BusinessException;
use App\Shared\Money\Money;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\BusinessTime;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Event;

final class PurchaseOrderService implements PurchaseOrderPort
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly ProductCatalog $products,
        private readonly SequenceGenerator $sequences,
        private readonly AuditLogger $audit,
        private readonly BusinessTime $time,
    ) {}

    /**
     * @return list<PurchaseOrderData>
     */
    public function listAll(?string $status = null): array
    {
        $query = PurchaseOrder::query()
            ->with(['supplier:id,name', 'items'])
            ->orderByDesc('id');

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        return $query->get()->map(fn (PurchaseOrder $po): PurchaseOrderData => $this->toData($po))->values()->all();
    }

    public function find(int $purchaseOrderId): ?PurchaseOrderData
    {
        $po = PurchaseOrder::query()->with(['supplier:id,name', 'items'])->find($purchaseOrderId);

        return $po ? $this->toData($po) : null;
    }

    /**
     * @param  list<array{variant_unit_id: int, quantity: int, unit_cost: int|string}>  $items
     */
    public function create(
        int $supplierId,
        int $warehouseId,
        array $items,
        ?string $expectedDate = null,
        ?string $note = null,
        bool $markAsOrdered = true,
        ?int $actorAdminId = null,
        ?string $actorName = null,
    ): PurchaseOrderData {
        if ($items === []) {
            throw new BusinessException('Đơn mua hàng phải có ít nhất một dòng sản phẩm.', 'purchase_order.empty_items');
        }

        $po = $this->db->transaction(function () use (
            $supplierId,
            $warehouseId,
            $items,
            $expectedDate,
            $note,
            $markAsOrdered,
            $actorAdminId,
            $actorName,
        ): PurchaseOrder {
            $supplier = Supplier::query()->findOrFail($supplierId);
            if (! $supplier->is_active) {
                throw new BusinessException('Nhà cung cấp đã ngừng hoạt động.', 'purchase_order.inactive_supplier');
            }

            $now = $this->time->now();
            $code = $this->sequences->next('PURCHASE_ORDER', 'PO');

            $po = PurchaseOrder::query()->create([
                'code' => $code,
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouseId,
                'status' => $markAsOrdered ? PurchaseOrderStatus::ORDERED : PurchaseOrderStatus::DRAFT,
                'order_date' => $this->time->businessDate($now),
                'expected_date' => $expectedDate !== null && $expectedDate !== '' ? $expectedDate : null,
                'note' => $note,
                'created_by_admin_id' => $actorAdminId ?? 1,
                'ordered_at' => $markAsOrdered ? $now : null,
            ]);

            $subtotal = Money::zero();

            foreach ($items as $line) {
                $unitId = (int) $line['variant_unit_id'];
                $quantity = (int) $line['quantity'];
                if ($quantity < 1) {
                    throw new BusinessException('Số lượng đặt mua phải lớn hơn 0.', 'purchase_order.invalid_quantity');
                }

                $unit = $this->products->findSellableUnit($unitId);
                if ($unit === null) {
                    throw new BusinessException("Không tìm thấy đơn vị sản phẩm #{$unitId}.", 'purchase_order.unit_not_found');
                }

                $unitCost = Money::fromDecimal((string) $line['unit_cost']);
                if ($unitCost->isNegative()) {
                    throw new BusinessException('Đơn giá nhập không được âm.', 'purchase_order.negative_cost');
                }

                $lineTotal = $unitCost->multiply($quantity);
                $subtotal = $subtotal->add($lineTotal);

                PurchaseOrderItem::query()->create([
                    'purchase_order_id' => $po->id,
                    'product_variant_id' => $unit->variantId,
                    'product_variant_unit_id' => $unit->variantUnitId,
                    'unit_name' => $unit->unitName,
                    'conversion_factor' => $unit->conversionFactor,
                    'quantity' => $quantity,
                    'basis_quantity' => $quantity * $unit->conversionFactor,
                    'received_basis_quantity' => 0,
                    'unit_cost' => bcdiv((string) $unitCost->amount(), '1', 4),
                    'line_total' => $lineTotal->toDecimal(),
                ]);
            }

            $po->subtotal_amount = $subtotal->toDecimal();
            $po->total_amount = $subtotal->toDecimal();
            $po->save();

            $this->audit->record(
                module: 'Supplier',
                action: 'purchase_order.created',
                auditableType: 'PURCHASE_ORDER',
                auditableId: $po->id,
                new: ['code' => $po->code, 'status' => $po->status->value, 'total_amount' => $subtotal->amount()],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $po;
        });

        if ($po->status === PurchaseOrderStatus::ORDERED) {
            Event::dispatch(new PurchaseOrderPlaced($po->id, $po->code));
        }

        $po->load(['supplier:id,name', 'items']);

        return $this->toData($po);
    }

    public function markOrdered(int $purchaseOrderId, ?int $actorAdminId = null, ?string $actorName = null): PurchaseOrderData
    {
        $po = $this->db->transaction(function () use ($purchaseOrderId, $actorAdminId, $actorName): PurchaseOrder {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrderId);

            if ($po->status !== PurchaseOrderStatus::DRAFT) {
                throw new BusinessException('Chỉ có thể đặt hàng đơn ở trạng thái Nháp.', 'purchase_order.invalid_transition');
            }

            $po->status = PurchaseOrderStatus::ORDERED;
            $po->ordered_at = $this->time->now();
            $po->save();

            $this->audit->record(
                module: 'Supplier',
                action: 'purchase_order.ordered',
                auditableType: 'PURCHASE_ORDER',
                auditableId: $po->id,
                old: ['status' => PurchaseOrderStatus::DRAFT->value],
                new: ['status' => PurchaseOrderStatus::ORDERED->value],
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $po;
        });

        Event::dispatch(new PurchaseOrderPlaced($po->id, $po->code));
        $po->load(['supplier:id,name', 'items']);

        return $this->toData($po);
    }

    public function cancel(int $purchaseOrderId, string $reason, ?int $actorAdminId = null, ?string $actorName = null): PurchaseOrderData
    {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new BusinessException('Vui lòng nhập lý do hủy đơn mua hàng.', 'purchase_order.cancel_reason_required');
        }

        $po = $this->db->transaction(function () use ($purchaseOrderId, $trimmedReason, $actorAdminId, $actorName): PurchaseOrder {
            $po = PurchaseOrder::query()->with('items')->lockForUpdate()->findOrFail($purchaseOrderId);

            if (! in_array($po->status, [PurchaseOrderStatus::DRAFT, PurchaseOrderStatus::ORDERED], true)) {
                throw new BusinessException('Không thể hủy đơn mua hàng đã nhập kho hoặc đã hủy.', 'purchase_order.cannot_cancel');
            }

            $oldStatus = $po->status->value;
            $po->status = PurchaseOrderStatus::CANCELLED;
            $po->cancelled_at = $this->time->now();
            $po->cancel_reason = $trimmedReason;
            $po->save();

            $this->audit->record(
                module: 'Supplier',
                action: 'purchase_order.cancelled',
                auditableType: 'PURCHASE_ORDER',
                auditableId: $po->id,
                old: ['status' => $oldStatus],
                new: ['status' => PurchaseOrderStatus::CANCELLED->value],
                reason: $trimmedReason,
                actor: $this->actor($actorAdminId, $actorName),
            );

            return $po;
        });

        $po->load(['supplier:id,name', 'items']);

        return $this->toData($po);
    }

    /**
     * @param  array<int, int>  $receivedBasisByItemId
     */
    public function recordReceivedQuantities(int $purchaseOrderId, array $receivedBasisByItemId): PurchaseOrderData
    {
        $po = $this->db->transaction(function () use ($purchaseOrderId, $receivedBasisByItemId): PurchaseOrder {
            $po = PurchaseOrder::query()->with('items')->lockForUpdate()->findOrFail($purchaseOrderId);

            if (! in_array($po->status, [PurchaseOrderStatus::ORDERED, PurchaseOrderStatus::PARTIALLY_RECEIVED], true)) {
                throw new BusinessException('Đơn mua hàng không ở trạng thái cho phép nhận hàng.', 'purchase_order.not_receivable');
            }

            foreach ($po->items as $item) {
                $delta = $receivedBasisByItemId[$item->id] ?? 0;
                if ($delta > 0) {
                    $item->received_basis_quantity += $delta;
                    $item->save();
                }
            }

            $allReceived = $po->items->every(fn (PurchaseOrderItem $item): bool => $item->received_basis_quantity >= $item->basis_quantity);
            $anyReceived = $po->items->some(fn (PurchaseOrderItem $item): bool => $item->received_basis_quantity > 0);

            if ($allReceived) {
                $po->status = PurchaseOrderStatus::RECEIVED;
            } elseif ($anyReceived) {
                $po->status = PurchaseOrderStatus::PARTIALLY_RECEIVED;
            }

            $po->save();

            return $po;
        });

        Event::dispatch(new PurchaseOrderReceived($po->id, $po->status->value));
        $po->load(['supplier:id,name', 'items']);

        return $this->toData($po);
    }

    private function toData(PurchaseOrder $po): PurchaseOrderData
    {
        $items = $po->items->map(fn (PurchaseOrderItem $item): PurchaseOrderItemData => new PurchaseOrderItemData(
            id: $item->id,
            purchaseOrderId: $item->purchase_order_id,
            productVariantId: $item->product_variant_id,
            productVariantUnitId: $item->product_variant_unit_id,
            unitName: $item->unit_name,
            conversionFactor: $item->conversion_factor,
            quantity: $item->quantity,
            basisQuantity: $item->basis_quantity,
            receivedBasisQuantity: $item->received_basis_quantity,
            unitCost: $item->unit_cost,
            lineTotal: Money::fromDecimal($item->line_total),
        ))->values()->all();

        return new PurchaseOrderData(
            id: $po->id,
            code: $po->code,
            supplierId: $po->supplier_id,
            supplierName: $po->supplier->name,
            warehouseId: $po->warehouse_id,
            status: $po->status,
            orderDate: $po->order_date,
            expectedDate: $po->expected_date,
            subtotalAmount: Money::fromDecimal($po->subtotal_amount),
            discountAmount: Money::fromDecimal($po->discount_amount),
            totalAmount: Money::fromDecimal($po->total_amount),
            note: $po->note,
            items: $items,
        );
    }

    /**
     * @return array{type?: string, id?: int|null, name?: string|null}
     */
    private function actor(?int $adminId, ?string $name): array
    {
        if ($adminId === null) {
            return ['type' => AuditLogger::ACTOR_SYSTEM];
        }

        return [
            'type' => AuditLogger::ACTOR_ADMIN,
            'id' => $adminId,
            'name' => $name,
        ];
    }
}
