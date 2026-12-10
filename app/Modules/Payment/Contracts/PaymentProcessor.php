<?php

declare(strict_types=1);

namespace App\Modules\Payment\Contracts;

use App\Modules\Payment\DTOs\PaymentData;
use App\Modules\Payment\DTOs\RefundData;
use App\Modules\Payment\Enums\RefundReasonType;

interface PaymentProcessor
{
    public function recordOrderPayment(
        int $orderId,
        string $methodCode,
        string $amount,
        ?string $tenderedAmount = null,
        ?string $referenceNo = null,
        ?string $idempotencyKey = null,
        ?int $actorAdminId = null,
        ?string $note = null,
        ?string $businessDate = null,
    ): PaymentData;

    public function createPendingGatewayPayment(
        int $orderId,
        string $gatewayCode,
        string $returnUrl,
        string $ipnUrl,
        ?string $idempotencyKey = null,
    ): PaymentData;

    /**
     * Online gateways with credentials configured (shown at checkout).
     *
     * @return list<string>
     */
    public function availableGatewayCodes(): array;

    public function recordDebtRepaymentPayment(
        int $customerId,
        string $methodCode,
        string $amount,
        ?string $referenceNo = null,
        ?string $idempotencyKey = null,
        ?int $actorAdminId = null,
        ?string $note = null,
        ?string $businessDate = null,
    ): PaymentData;

    public function createRefundObligation(
        int $orderId,
        int $customerId,
        string $amount,
        RefundReasonType $reasonType,
        ?string $reason = null,
        ?int $actorAdminId = null,
    ): RefundData;

    public function recordRefundPayout(
        int $refundId,
        string $methodCode,
        string $amount,
        ?string $referenceNo = null,
        ?string $idempotencyKey = null,
        ?int $actorAdminId = null,
        ?string $note = null,
    ): PaymentData;

    /**
     * @param  array{q?: string|null, method?: string|null, purpose?: string|null, status?: string|null, order_id?: int|null, customer_id?: int|null}  $filters
     * @return list<PaymentData>
     */
    public function listPayments(array $filters = [], int $limit = 100): array;

    /**
     * @param  array{order_id?: int|null, status?: string|null}  $filters
     * @return list<RefundData>
     */
    public function listRefunds(array $filters = [], int $limit = 100): array;

    public function findPayment(int $paymentId): ?PaymentData;
}
