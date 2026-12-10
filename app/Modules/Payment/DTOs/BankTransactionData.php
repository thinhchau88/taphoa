<?php

declare(strict_types=1);

namespace App\Modules\Payment\DTOs;

use App\Modules\Payment\Enums\BankTransactionStatus;
use Carbon\CarbonInterface;

final readonly class BankTransactionData
{
    public function __construct(
        public int $id,
        public string $bankReference,
        public string $amount,
        public CarbonInterface $transferredAt,
        public ?string $content,
        public ?string $senderName,
        public string $source,
        public BankTransactionStatus $status,
        public ?int $matchedOrderId,
        public ?string $matchedOrderCode,
        public ?string $matchNote,
        public ?int $paymentId,
        public string $excessAmount,
        public ?string $rejectReason,
        public CarbonInterface $createdAt,
    ) {}
}
