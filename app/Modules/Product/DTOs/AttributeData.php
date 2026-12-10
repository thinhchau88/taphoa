<?php

declare(strict_types=1);

namespace App\Modules\Product\DTOs;

use App\Modules\Product\Enums\AttributeInputType;

/**
 * @param  list<AttributeValueData>  $values
 */
final readonly class AttributeData
{
    /**
     * @param  list<AttributeValueData>  $values
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public AttributeInputType $inputType,
        public bool $isVariantDefining,
        public bool $isFilterable,
        public bool $isVisible,
        public int $sortOrder,
        public array $values = [],
    ) {}
}
