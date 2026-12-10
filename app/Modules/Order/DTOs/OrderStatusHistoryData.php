<?php

declare(strict_types=1);

namespace App\Modules\Order\DTOs;

use Carbon\CarbonInterface;

final readonly class OrderStatusHistoryData
{
    public function __construct(
        public int $id,
        public int $orderId,
        public ?string $fromStatus,
        public string $toStatus,
        public string $actorType,
        public ?int $actorId,
        public ?string $actorName,
        public ?string $note,
        public CarbonInterface $createdAt,
    ) {}
}
