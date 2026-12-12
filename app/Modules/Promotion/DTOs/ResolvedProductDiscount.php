<?php

declare(strict_types=1);

namespace App\Modules\Promotion\DTOs;

use App\Modules\Promotion\Enums\DiscountType;
use App\Shared\Money\Money;

final readonly class ResolvedProductDiscount
{
    public function __construct(
        public int $discountId,
        public int $productId,
        public int $variantUnitId,
        public DiscountType $discountType,
        public string $discountValue,
        public Money $originalUnitPrice,
        public Money $discountPerUnit,
        public Money $finalUnitPrice,
        public string $label,
        public ?string $endsAtIso,
        public bool $wasCapped = false,
    ) {}

    /**
     * Format matching <x-storefront.product-card :discount="..." /> props.
     *
     * @return array{
     *     label: string,
     *     original_price_formatted: string,
     *     final_price_formatted: string,
     *     ends_at_iso: string|null
     * }
     */
    public function toCardArray(): array
    {
        return [
            'label' => $this->label,
            'original_price_formatted' => $this->originalUnitPrice->format(),
            'final_price_formatted' => $this->finalUnitPrice->format(),
            'ends_at_iso' => $this->endsAtIso,
        ];
    }
}
