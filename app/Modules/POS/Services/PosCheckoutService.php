<?php

declare(strict_types=1);

namespace App\Modules\POS\Services;

use App\Modules\Order\DTOs\OrderData;
use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Role\Contracts\PermissionChecker;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\DTOs\SaleLineInput;
use App\Modules\Sales\DTOs\SalePaymentInput;
use App\Shared\Exceptions\BusinessException;

final class PosCheckoutService
{
    public function __construct(
        private readonly PosCartService $cart,
        private readonly SaleCheckout $sales,
        private readonly PermissionChecker $permissions,
    ) {}

    /**
     * @param  list<array{method_code: string, amount: string|int|float, tendered_amount?: string|int|float|null, reference_no?: string|null}>  $paymentsInput
     */
    public function checkout(
        array $paymentsInput,
        int $actorAdminId,
        string $actorName,
        ?string $note = null,
        ?string $idempotencyKey = null,
    ): OrderData {
        $state = $this->cart->getState();
        if ($state['lines'] === []) {
            throw new BusinessException('Giỏ hàng POS đang trống.', 'pos.empty_cart');
        }

        $hasManualDiscount = (float) $state['order_discount_amount'] > 0;
        $lines = [];
        foreach ($state['lines'] as $line) {
            if ((float) $line['manual_discount_amount'] > 0) {
                $hasManualDiscount = true;
            }
            $lines[] = new SaleLineInput(
                variantUnitId: $line['variant_unit_id'],
                quantity: $line['quantity'],
                manualDiscountAmount: $line['manual_discount_amount'],
            );
        }

        if ($hasManualDiscount && ! $this->permissions->adminHasPermission($actorAdminId, 'pos.discount')) {
            throw new BusinessException('Bạn không có quyền áp dụng giảm giá thủ công tại quầy.', 'pos.discount_unauthorized');
        }

        $salePayments = [];
        $primaryMethod = 'CREDIT';
        foreach ($paymentsInput as $item) {
            $method = strtoupper(trim($item['method_code']));
            if (! in_array($method, ['CASH', 'BANK_TRANSFER', 'MOMO', 'ZALOPAY', 'CREDIT'], true)) {
                throw new BusinessException("Phương thức [{$method}] không hợp lệ tại quầy POS.", 'pos.invalid_payment_method');
            }

            if ($primaryMethod === 'CREDIT') {
                $primaryMethod = $method;
            }

            // CREDIT is settled as an unpaid remainder posted to the CreditLedger by PlacePosOrderAction.
            if ($method === 'CREDIT') {
                continue;
            }

            $amountStr = (string) $item['amount'];
            if ((float) $amountStr <= 0) {
                continue;
            }

            $salePayments[] = new SalePaymentInput(
                methodCode: $method,
                amount: $amountStr,
                tenderedAmount: isset($item['tendered_amount']) && $item['tendered_amount'] !== '' ? (string) $item['tendered_amount'] : null,
                referenceNo: isset($item['reference_no']) && trim((string) $item['reference_no']) !== '' ? trim((string) $item['reference_no']) : null,
            );
        }

        $order = $this->sales->placePosOrder(new PlaceSaleRequest(
            channel: OrderChannel::POS,
            fulfilmentType: FulfilmentType::COUNTER,
            customerId: $state['customer_id'],
            paymentMethodCode: $primaryMethod,
            lines: $lines,
            payments: $salePayments,
            orderDiscountAmount: $state['order_discount_amount'],
            note: $note ?? $state['note'],
            idempotencyKey: $idempotencyKey,
            actorAdminId: $actorAdminId,
            actorName: $actorName,
        ));

        $this->cart->clear();

        return $order;
    }
}
