<?php

declare(strict_types=1);

namespace App\Modules\Payment\Contracts;

/** Scheduled housekeeping for online payments that were started but not confirmed. */
interface PendingGatewayPayments
{
    /**
     * Ask each provider about PENDING transactions that have not expired yet.
     *
     * @return array{checked: int, paid: int, failed: int, still_pending: int, errors: int}
     */
    public function queryPending(): array;

    /**
     * Expire PENDING online payments past their deadline: a last status query, then the payment is
     * EXPIRED and its unpaid order is cancelled (stock released).
     *
     * @return array{checked: int, paid: int, expired: int, orders_cancelled: int, errors: int}
     */
    public function expirePending(): array;
}
