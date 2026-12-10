<?php

declare(strict_types=1);

namespace App\Modules\Brand\Contracts;

use App\Modules\Brand\DTOs\BrandData;

interface BrandCatalog
{
    /**
     * @return list<BrandData>
     */
    public function listAll(): array;

    /**
     * @return list<BrandData>
     */
    public function listActive(): array;

    public function find(int $brandId): ?BrandData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): BrandData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $brandId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): BrandData;

    public function delete(int $brandId, ?int $actorAdminId = null, ?string $actorName = null): void;
}
