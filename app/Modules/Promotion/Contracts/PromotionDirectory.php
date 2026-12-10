<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Contracts;

use App\Modules\Promotion\DTOs\PromotionData;

interface PromotionDirectory
{
    /**
     * @return list<PromotionData>
     */
    public function listActive(): array;

    public function calculateDiscount(string $code, string $subtotal): string;
}
