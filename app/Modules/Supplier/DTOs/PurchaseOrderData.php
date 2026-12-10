<?php

declare(strict_types=1);

namespace App\Modules\Supplier\DTOs;

use App\Modules\Supplier\Enums\PurchaseOrderStatus;
use App\Shared\Money\Money;
use Carbon\CarbonInterface;

/**
 * @param  list<PurchaseOrderItemData>  $items
 */
final readonly class PurchaseOrderData
{
    /**
     * @param  list<PurchaseOrderItemData>  $items
     */
    public function __construct(
        public int $id,
        public string $code,
        public int $supplierId,
        public string $supplierName,
        public int $warehouseId,
        public PurchaseOrderStatus $status,
        public CarbonInterface $orderDate,
        public ?CarbonInterface $expectedDate,
        public Money $subtotalAmount,
        public Money $discountAmount,
        public Money $totalAmount,
        public ?string $note,
        public array $items = [],
    ) {}
}
