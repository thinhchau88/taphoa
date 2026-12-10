<?php

declare(strict_types=1);

namespace App\Modules\Category\Contracts;

use App\Modules\Category\DTOs\CategoryData;

interface CategoryCatalog
{
    /**
     * @return list<CategoryData>
     */
    public function listAll(): array;

    /**
     * @return list<CategoryData>
     */
    public function listActive(): array;

    /**
     * @return list<CategoryData>
     */
    public function listFeatured(): array;

    /**
     * @return list<int>
     */
    public function selfAndDescendantIds(int $categoryId): array;

    public function find(int $categoryId): ?CategoryData;

    public function findBySlug(string $slug): ?CategoryData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): CategoryData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $categoryId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): CategoryData;

    public function delete(int $categoryId, ?int $actorAdminId = null, ?string $actorName = null): void;
}
