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

    /**
     * Attributes scoped to a category (inheriting from nearest configured ancestor category).
     * When neither the category nor its ancestors have configured attributes, returns all attributes
     * if `$fallbackToAll` is true, or an empty list if false.
     *
     * @return list<AttributeData>
     */
    public function listForCategory(int $categoryId, bool $fallbackToAll = true): array;

    /**
     * Attribute IDs directly configured on this category (without parent inheritance).
     *
     * @return list<int>
     */
    public function listDirectAttributeIdsForCategory(int $categoryId): array;

    /**
     * Replace the direct attribute assignments for a category.
     *
     * @param  list<int>  $attributeIds
     */
    public function syncCategoryAttributes(int $categoryId, array $attributeIds, ?int $actorAdminId = null, ?string $actorName = null): void;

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
