<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

use App\Modules\Inventory\Enums\GoodsReceiptStatus;
use App\Shared\Money\Money;
use Carbon\CarbonInterface;

final readonly class GoodsReceiptDetailData
{
    /**
     * @param  list<GoodsReceiptItemData>  $items
     * @param  list<GoodsReceiptImageData>  $images
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $type,
        public ?int $supplierId,
        public ?string $supplierName,
        public ?int $purchaseOrderId,
        public ?string $purchaseOrderCode,
        public int $warehouseId,
        public GoodsReceiptStatus $status,
        public ?CarbonInterface $receivedAt,
        public ?CarbonInterface $postedAt,
        public ?string $supplierInvoiceNo,
        public Money $subtotalAmount,
        public Money $discountAmount,
        public Money $totalAmount,
        public ?string $note,
        public int $createdByAdminId,
        public ?string $createdByAdminName,
        public ?int $postedByAdminId,
        public ?string $postedByAdminName,
        public array $items,
        public array $images,
    ) {}
}
