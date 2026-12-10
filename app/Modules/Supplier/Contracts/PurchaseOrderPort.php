<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Contracts;

use App\Modules\Supplier\DTOs\PurchaseOrderData;

interface PurchaseOrderPort
{
    /**
     * @return list<PurchaseOrderData>
     */
    public function listAll(?string $status = null): array;

    public function find(int $purchaseOrderId): ?PurchaseOrderData;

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
    ): PurchaseOrderData;

    public function markOrdered(int $purchaseOrderId, ?int $actorAdminId = null, ?string $actorName = null): PurchaseOrderData;

    public function cancel(int $purchaseOrderId, string $reason, ?int $actorAdminId = null, ?string $actorName = null): PurchaseOrderData;

    /**
     * @param  array<int, int>  $receivedBasisByItemId  [purchase_order_item_id => basis_quantity_delta]
     */
    public function recordReceivedQuantities(int $purchaseOrderId, array $receivedBasisByItemId): PurchaseOrderData;
}
