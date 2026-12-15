<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

use App\Modules\Inventory\Enums\GoodsReceiptStatus;
use App\Shared\Money\Money;
use Carbon\CarbonInterface;

final readonly class GoodsReceiptData
{
    public function __construct(
        public int $id,
        public string $code,
        public string $type,
        public ?int $supplierId,
        public ?int $purchaseOrderId,
        public int $warehouseId,
        public GoodsReceiptStatus $status,
        public ?CarbonInterface $receivedAt,
        public Money $totalAmount,
        public ?string $note,
        public ?int $createdByAdminId = null,
        public ?string $createdByAdminName = null,
        public int $itemCount = 0,
        public int $imageCount = 0,
        public ?string $supplierInvoiceNo = null,
    ) {}
}
