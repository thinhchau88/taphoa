<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Contracts;

use App\Modules\Supplier\DTOs\SupplierData;

interface SupplierDirectory
{
    /**
     * @return list<SupplierData>
     */
    public function listAll(?string $search = null): array;

    /**
     * @return list<SupplierData>
     */
    public function listActive(): array;

    public function find(int $supplierId): ?SupplierData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): SupplierData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $supplierId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): SupplierData;

    public function delete(int $supplierId, ?int $actorAdminId = null, ?string $actorName = null): void;
}
