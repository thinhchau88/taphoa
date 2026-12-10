<?php

declare(strict_types=1);

namespace App\Modules\Payment\DTOs;

use App\Modules\Payment\Enums\RefundReasonType;
use App\Modules\Payment\Enums\RefundStatus;
use Carbon\CarbonInterface;

final readonly class RefundData
{
    public function __construct(
        public int $id,
        public string $code,
        public int $orderId,
        public int $customerId,
        public RefundReasonType $reasonType,
        public ?string $reason,
        public string $amount,
        public string $refundedAmount,
        public RefundStatus $status,
        public ?CarbonInterface $completedAt,
    ) {}
}
