<?php

declare(strict_types=1);

namespace App\Modules\Product\Contracts;

use App\Modules\Product\DTOs\AttributeData;
use App\Modules\Product\DTOs\AttributeValueData;

interface AttributeCatalog
{
    /**
     * @return list<AttributeData>
     */
    public function listAll(): array;

    public function find(int $attributeId): ?AttributeData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createAttribute(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): AttributeData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateAttribute(int $attributeId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): AttributeData;

    public function deleteAttribute(int $attributeId, ?int $actorAdminId = null, ?string $actorName = null): void;

    public function addValue(int $attributeId, string $value, ?string $colorHex = null, int $sortOrder = 0): AttributeValueData;

    public function removeValue(int $attributeId, int $valueId): void;
}
