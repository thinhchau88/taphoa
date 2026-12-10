<?php

declare(strict_types=1);

namespace App\Modules\Order\Contracts;

use App\Modules\Order\DTOs\CustomerOrderStats;
use App\Modules\Order\DTOs\OrderData;
use Illuminate\Pagination\LengthAwarePaginator;

interface OrderDirectory
{
    /**
     * @param  array{q?: string|null, channel?: string|null, status?: string|null, payment_status?: string|null, customer_id?: int|null}  $filters
     * @return list<OrderData>
     */
    public function list(array $filters = [], int $limit = 100): array;

    /**
     * Paginated admin search. `q` matches order code, customer name and phone;
     * `from`/`to` are shop-time dates (Y-m-d) and filter on the order time.
     *
     * @param  array{q?: string|null, channel?: string|null, status?: string|null, payment_status?: string|null, customer_id?: int|null, from?: string|null, to?: string|null}  $filters
     * @return LengthAwarePaginator<int, OrderData>
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator;

    public function customerStats(int $customerId): CustomerOrderStats;

    /**
     * Ids of customers whose orders were delivered to an address matching the text.
     *
     * @return list<int>
     */
    public function customerIdsByDeliveryAddress(string $text, int $limit = 200): array;

    public function find(int $orderId): ?OrderData;

    public function findByCode(string $code): ?OrderData;

    public function findByIdempotencyKey(string $idempotencyKey): ?OrderData;
}
