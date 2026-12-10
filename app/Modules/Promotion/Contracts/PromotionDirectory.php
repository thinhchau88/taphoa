<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Contracts;

use App\Modules\Promotion\DTOs\PromotionData;
use App\Modules\Promotion\DTOs\PromotionLineInput;
use App\Modules\Promotion\DTOs\PromotionResult;

/**
 * Storefront-facing promotion engine: listing, evaluation (read-only) and usage bookkeeping.
 */
interface PromotionDirectory
{
    /**
     * Promotions that are active now and not exhausted.
     *
     * @return list<PromotionData>
     */
    public function listActive(): array;

    /**
     * Validates a coupon code for a buyer and lines and returns the discount.
     * One coupon per order: callers pass a single code. Throws BusinessException when it does not apply.
     *
     * @param  list<PromotionLineInput>  $lines
     */
    public function evaluate(string $code, int $customerId, array $lines): PromotionResult;

    /**
     * Reserves one usage (re-checking the limits under a row lock). Returns the usage id.
     */
    public function reserveUsage(PromotionResult $result, int $customerId): int;

    /** Binds a reserved usage to the placed order; a duplicate for the same order is released instead. */
    public function attachOrder(int $usageId, int $orderId): void;

    /** Gives back a reserved usage (order placement failed). */
    public function releaseUsage(int $usageId): void;

    /** Gives back the usage consumed by an order (cancellation). Idempotent. */
    public function revertForOrder(int $orderId): void;
}
