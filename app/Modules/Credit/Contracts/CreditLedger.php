<?php

declare(strict_types=1);

namespace App\Modules\Credit\Contracts;

use App\Modules\Credit\DTOs\CreditAccountData;
use App\Modules\Credit\DTOs\CreditTransactionData;
use App\Modules\Credit\DTOs\CustomerDebtData;

interface CreditLedger
{
    /**
     * @return list<CreditAccountData>
     */
    public function listAccounts(int $limit = 100): array;

    public function findAccountByCustomer(int $customerId): ?CreditAccountData;

    /**
     * @return list<CustomerDebtData>
     */
    public function listDebtsByCustomer(int $customerId): array;

    /**
     * @return list<CreditTransactionData>
     */
    public function listTransactionsByCustomer(int $customerId, int $limit = 100): array;

    public function postOrderDebt(
        int $orderId,
        int $customerId,
        string $amount,
        ?int $actorAdminId = null,
        ?string $actorName = null,
    ): CreditTransactionData;

    /**
     * Closes the unpaid part of an order's receivable because the order was cancelled. Money
     * already repaid stays with the order (it becomes a refund obligation); the remaining
     * outstanding amount is removed from the ledger with an ADJUSTMENT row.
     *
     * @return CreditTransactionData|null null when the order has no open receivable
     */
    public function cancelOrderDebt(
        int $orderId,
        string $reason,
        ?int $actorAdminId = null,
        ?string $actorName = null,
    ): ?CreditTransactionData;

    /**
     * @param  list<int>  $debtIds
     */
    public function recordRepayment(
        int $customerId,
        string $methodCode,
        string $amount,
        array $debtIds = [],
        ?string $referenceNo = null,
        ?string $idempotencyKey = null,
        ?int $actorAdminId = null,
        ?string $actorName = null,
        ?string $note = null,
    ): CreditTransactionData;

    /**
     * @param  list<int>  $debtIds
     */
    public function adjust(
        int $customerId,
        string $signedAmount,
        string $reason,
        int $actorAdminId,
        string $actorName,
        array $debtIds = [],
    ): CreditTransactionData;

    public function reverse(
        int $transactionId,
        string $reason,
        int $actorAdminId,
        string $actorName,
    ): CreditTransactionData;

    /**
     * @param  list<int>  $debtIds
     */
    public function writeOff(
        int $customerId,
        array $debtIds,
        string $reason,
        int $actorAdminId,
        string $actorName,
    ): CreditTransactionData;
}
