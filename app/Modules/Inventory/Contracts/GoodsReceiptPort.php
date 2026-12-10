<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

use App\Modules\Inventory\DTOs\GoodsReceiptData;

interface GoodsReceiptPort
{
    /**
     * @return list<GoodsReceiptData>
     */
    public function listReceipts(): array;

    public function findReceipt(int $receiptId): ?GoodsReceiptData;

    /**
     * @param  list<array{
     *     variant_unit_id: int,
     *     quantity: int,
     *     unit_cost: int|string,
     *     batch_code?: string|null,
     *     manufactured_on?: string|null,
     *     expires_on?: string|null,
     *     purchase_order_item_id?: int|null,
     * }>  $items
     */
    public function createAndPostReceipt(
        array $items,
        ?int $supplierId = null,
        ?int $purchaseOrderId = null,
        ?string $supplierInvoiceNo = null,
        ?string $note = null,
        int $actorAdminId = 1,
        string $actorName = 'System',
    ): GoodsReceiptData;
}
