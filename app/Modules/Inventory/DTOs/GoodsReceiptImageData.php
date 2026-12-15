<?php

declare(strict_types=1);

namespace App\Modules\Inventory\DTOs;

use Carbon\CarbonInterface;

final readonly class GoodsReceiptImageData
{
    public function __construct(
        public int $id,
        public int $goodsReceiptId,
        public string $path,
        public ?string $originalName,
        public ?string $caption,
        public int $sortOrder,
        public ?int $uploadedByAdminId,
        public ?string $uploadedByAdminName,
        public CarbonInterface $createdAt,
    ) {}
}
