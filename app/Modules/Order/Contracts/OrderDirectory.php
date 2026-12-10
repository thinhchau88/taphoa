<?php

declare(strict_types=1);

namespace App\Modules\Order\Contracts;

use App\Modules\Order\DTOs\OrderData;

interface OrderDirectory
{
    /**
     * @param  array{q?: string|null, channel?: string|null, status?: string|null, payment_status?: string|null, customer_id?: int|null}  $filters
     * @return list<OrderData>
     */
    public function list(array $filters = [], int $limit = 100): array;

    public function find(int $orderId): ?OrderData;

    public function findByCode(string $code): ?OrderData;

    public function findByIdempotencyKey(string $idempotencyKey): ?OrderData;
}
