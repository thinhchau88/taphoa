<?php

declare(strict_types=1);

namespace App\Modules\Credit\DTOs;

use App\Modules\Credit\Enums\CustomerDebtSourceType;
use App\Modules\Credit\Enums\CustomerDebtStatus;
use Carbon\CarbonInterface;

final readonly class CustomerDebtData
{
    public function __construct(
        public int $id,
        public int $creditAccountId,
        public int $customerId,
        public ?int $orderId,
        public CustomerDebtSourceType $sourceType,
        public string $originalAmount,
        public string $settledAmount,
        public string $outstandingAmount,
        public CustomerDebtStatus $status,
        public CarbonInterface $openedAt,
        public ?CarbonInterface $settledAt,
        public ?string $note,
    ) {}
}
