<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

use App\Modules\Inventory\DTOs\GoodsReceiptData;
use App\Modules\Inventory\DTOs\GoodsReceiptDetailData;
use App\Modules\Inventory\DTOs\GoodsReceiptImageData;

interface GoodsReceiptPort
{
    /**
     * @return list<GoodsReceiptData>
     */
    public function listReceipts(): array;

    public function findReceipt(int $receiptId): ?GoodsReceiptData;

    public function findReceiptDetail(int $receiptId): ?GoodsReceiptDetailData;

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
     * @param  list<array{path: string, original_name?: string|null, caption?: string|null}>  $images
     */
    public function createAndPostReceipt(
        array $items,
        ?int $supplierId = null,
        ?int $purchaseOrderId = null,
        ?string $supplierInvoiceNo = null,
        ?string $note = null,
        int $actorAdminId = 1,
        string $actorName = 'System',
        array $images = [],
    ): GoodsReceiptData;

    /**
     * Append confirmation photos to an existing goods receipt without altering stock or financial records.
     *
     * @param  list<array{path: string, original_name?: string|null, caption?: string|null}>  $images
     * @return list<GoodsReceiptImageData>
     */
    public function attachImages(
        int $receiptId,
        array $images,
        int $actorAdminId,
        string $actorName,
    ): array;
}
