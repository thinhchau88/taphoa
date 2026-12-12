<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Contracts;

use App\Modules\Promotion\DTOs\ProductDiscountData;

interface ProductDiscountAdmin
{
    /**
     * @param  array{q?: string|null, status?: string|null}  $filters
     * @return list<ProductDiscountData>
     */
    public function listAdmin(array $filters = []): array;

    public function find(int $id): ?ProductDiscountData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, int $actorAdminId, string $actorName): ProductDiscountData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $id, array $attributes, int $actorAdminId, string $actorName): ProductDiscountData;

    public function toggle(int $id, int $actorAdminId, string $actorName): ProductDiscountData;

    public function delete(int $id, int $actorAdminId, string $actorName): void;

    /**
     * Lightweight product + selling-unit options for Admin product discount form.
     *
     * @return list<array{id: int, name: string, units: list<array{id: int, label: string}>}>
     */
    public function listProductOptions(): array;
}
