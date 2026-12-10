<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Contracts;

use App\Modules\Promotion\DTOs\PromotionData;

interface PromotionAdmin
{
    /**
     * @param  array{q?: string|null, status?: string|null}  $filters  status: active|inactive|scheduled|expired
     * @return list<PromotionData>
     */
    public function list(array $filters = []): array;

    public function find(int $promotionId): ?PromotionData;

    /**
     * @param  array<string, mixed>  $attributes  validated form data (dates already in UTC)
     */
    public function create(array $attributes, ?int $actorAdminId = null, ?string $actorName = null): PromotionData;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $promotionId, array $attributes, ?int $actorAdminId = null, ?string $actorName = null): PromotionData;

    public function setActive(int $promotionId, bool $active, ?int $actorAdminId = null, ?string $actorName = null): PromotionData;
}
