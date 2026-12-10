<?php

declare(strict_types=1);

namespace App\Modules\Product\DTOs;

use App\Modules\Product\Enums\VariantStatus;

/**
 * @param  list<VariantUnitData>  $units
 * @param  array<string, string>  $attributes
 */
final readonly class ProductVariantData
{
    /**
     * @param  list<VariantUnitData>  $units
     * @param  array<string, string>  $attributes
     */
    public function __construct(
        public int $id,
        public int $productId,
        public string $sku,
        public ?string $name,
        public string $optionSignature,
        public bool $isDefault,
        public VariantStatus $status,
        public ?int $weightGrams,
        public array $units = [],
        public array $attributes = [],
    ) {}

    public function basisUnit(): ?VariantUnitData
    {
        foreach ($this->units as $unit) {
            if ($unit->isBasis) {
                return $unit;
            }
        }

        return $this->units[0] ?? null;
    }
}
