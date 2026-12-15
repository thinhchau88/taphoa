<?php

declare(strict_types=1);

namespace App\Modules\Product\Contracts;

use App\Modules\Product\DTOs\UnitData;

interface UnitCatalog
{
    /**
     * @return list<UnitData>
     */
    public function listAll(): array;

    public function find(int $unitId): ?UnitData;

    /**
     * @param  array{code?: string|null, name: string, symbol?: string|null}  $attributes
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): UnitData;

    /**
     * @param  array{code?: string|null, name: string, symbol?: string|null}  $attributes
     */
    public function update(int $unitId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): UnitData;

    public function delete(int $unitId, ?int $actorAdminId = null, ?string $actorName = null): void;
}
