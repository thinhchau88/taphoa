<?php

declare(strict_types=1);

namespace App\Modules\Credit\DTOs;

use App\Modules\Credit\Enums\CreditTransactionType;
use Carbon\CarbonInterface;

final readonly class CreditTransactionData
{
    /**
     * @param  list<CreditAllocationData>  $allocations
     */
    public function __construct(
        public int $id,
        public int $creditAccountId,
        public int $customerId,
        public int $sequenceNo,
        public CreditTransactionType $type,
        public string $amount,
        public string $balanceAfter,
        public ?int $orderId,
        public ?int $paymentId,
        public ?int $reversesTransactionId,
        public ?string $reason,
        public string $actorType,
        public ?int $actorId,
        public ?string $actorName,
        public CarbonInterface $occurredAt,
        public array $allocations = [],
    ) {}
}
