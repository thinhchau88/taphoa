<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

use App\Shared\Money\Money;

final readonly class ReservationPieceData
{
    public function __construct(
        public int $reservationId,
        public int $variantUnitId,
        public int $batchId,
        public int $balanceId,
        public int $quantity,
        public ?Money $costAmount = null,
    ) {}
}
