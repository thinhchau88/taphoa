<?php

declare(strict_types=1);

namespace App\Modules\Sales\DTOs;

use App\Modules\Customer\DTOs\CustomerData;

final readonly class SaleQuoteData
{
    /**
     * @param  list<SaleQuoteLineData>  $lines
     */
    public function __construct(
        public CustomerData $customer,
        public int $priceListId,
        public string $priceListCode,
        public string $priceListName,
        public string $itemsSubtotal,
        public string $itemsDiscountTotal,
        public string $orderDiscountAmount,
        public string $shippingFee,
        public string $grandTotal,
        public array $lines,
    ) {}
}
