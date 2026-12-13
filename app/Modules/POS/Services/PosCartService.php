<?php

declare(strict_types=1);

namespace App\Modules\POS\Services;

use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\POS\DTOs\PosCustomerItemData;
use App\Modules\Role\Contracts\PermissionChecker;
use App\Modules\Sales\Contracts\SaleCheckout;
use App\Modules\Sales\DTOs\PlaceSaleRequest;
use App\Modules\Sales\DTOs\SaleLineInput;
use App\Modules\Sales\DTOs\SaleQuoteData;
use App\Shared\Exceptions\BusinessException;
use Illuminate\Contracts\Session\Session;

final class PosCartService
{
    private const SESSION_KEY = 'pos.cart';

    public function __construct(
        private readonly Session $session,
        private readonly CustomerDirectory $customers,
        private readonly PosCustomerService $posCustomers,
        private readonly SaleCheckout $sales,
        private readonly PermissionChecker $permissions,
    ) {}

    /**
     * @return array{
     *     customer: PosCustomerItemData,
     *     order_discount_amount: string,
     *     items: list<array<string, mixed>>,
     *     items_subtotal: string,
     *     items_discount_total: string,
     *     grand_total: string,
     *     can_discount: bool,
     *     can_convert: bool,
     *     note: ?string
     * }
     */
    public function summary(int $adminId): array
    {
        $state = $this->getState();
        $customer = $this->posCustomers->get($state['customer_id']);
        $canDiscount = $this->permissions->adminHasPermission($adminId, 'pos.discount');
        $canConvert = $this->permissions->adminHasPermission($adminId, 'inventory.convert');

        if ($state['lines'] === []) {
            return [
                'customer' => $customer,
                'order_discount_amount' => '0.00',
                'items' => [],
                'items_subtotal' => '0.00',
                'items_discount_total' => '0.00',
                'grand_total' => '0.00',
                'can_discount' => $canDiscount,
                'can_convert' => $canConvert,
                'note' => $state['note'],
            ];
        }

        $quote = $this->quoteState($state);

        $items = [];
        foreach ($quote->lines as $line) {
            $items[] = [
                'product_id' => $line->productId,
                'variant_id' => $line->productVariantId,
                'variant_unit_id' => $line->productVariantUnitId,
                'sku' => $line->sku,
                'product_name' => $line->productName,
                'variant_name' => $line->variantName,
                'unit_name' => $line->unitName,
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice,
                'discount_amount' => $line->discountAmount,
                'line_total' => $line->lineTotal,
                'net_amount' => $line->netAmount,
                'available_quantity' => $line->availableQuantity,
            ];
        }

        return [
            'customer' => $customer,
            'order_discount_amount' => $quote->orderDiscountAmount,
            'items' => $items,
            'items_subtotal' => $quote->itemsSubtotal,
            'items_discount_total' => $quote->itemsDiscountTotal,
            'grand_total' => $quote->grandTotal,
            'can_discount' => $canDiscount,
            'can_convert' => $canConvert,
            'note' => $state['note'],
        ];
    }

    public function setCustomer(int $customerId): void
    {
        $customer = $this->customers->find($customerId);
        if ($customer === null) {
            throw new BusinessException('Không tìm thấy khách hàng.', 'pos.customer_not_found');
        }

        $state = $this->getState();
        $state['customer_id'] = $customer->id;
        $this->putState($state);
    }

    public function addItem(int $variantUnitId, int $quantity = 1): void
    {
        if ($quantity <= 0) {
            throw new BusinessException('Số lượng thêm phải lớn hơn 0.', 'pos.invalid_quantity');
        }

        $state = $this->getState();
        $found = false;
        foreach ($state['lines'] as &$line) {
            if ($line['variant_unit_id'] === $variantUnitId) {
                $line['quantity'] += $quantity;
                $found = true;
                break;
            }
        }
        unset($line);

        if (! $found) {
            $state['lines'][] = [
                'variant_unit_id' => $variantUnitId,
                'quantity' => $quantity,
                'manual_discount_amount' => '0.00',
            ];
        }

        // Validate against PricingService + StockQuery immediately.
        $this->quoteState($state);
        $this->putState($state);
    }

    public function updateItem(int $variantUnitId, int $quantity, ?string $manualDiscountAmount, int $adminId): void
    {
        if ($quantity <= 0) {
            $this->removeItem($variantUnitId);

            return;
        }

        $discount = $manualDiscountAmount !== null && $manualDiscountAmount !== '' ? $manualDiscountAmount : null;
        if ($discount !== null && (float) $discount > 0 && ! $this->permissions->adminHasPermission($adminId, 'pos.discount')) {
            throw new BusinessException('Bạn không có quyền áp dụng giảm giá thủ công tại quầy.', 'pos.discount_unauthorized');
        }

        $state = $this->getState();
        $updated = false;
        foreach ($state['lines'] as &$line) {
            if ($line['variant_unit_id'] === $variantUnitId) {
                $line['quantity'] = $quantity;
                if ($discount !== null) {
                    $line['manual_discount_amount'] = $discount;
                }
                $updated = true;
                break;
            }
        }
        unset($line);

        if (! $updated) {
            throw new BusinessException('Sản phẩm không có trong giỏ hàng POS.', 'pos.item_not_in_cart');
        }

        $this->quoteState($state);
        $this->putState($state);
    }

    public function removeItem(int $variantUnitId): void
    {
        $state = $this->getState();
        $state['lines'] = array_values(array_filter(
            $state['lines'],
            fn (array $line): bool => $line['variant_unit_id'] !== $variantUnitId,
        ));
        $this->putState($state);
    }

    public function applyOrderDiscount(string $orderDiscountAmount, ?string $note, int $adminId): void
    {
        if ((float) $orderDiscountAmount > 0 && ! $this->permissions->adminHasPermission($adminId, 'pos.discount')) {
            throw new BusinessException('Bạn không có quyền áp dụng giảm giá toàn đơn tại quầy.', 'pos.discount_unauthorized');
        }

        $state = $this->getState();
        $state['order_discount_amount'] = $orderDiscountAmount;
        if ($note !== null) {
            $state['note'] = trim($note) !== '' ? trim($note) : null;
        }

        if ($state['lines'] !== []) {
            $this->quoteState($state);
        }

        $this->putState($state);
    }

    public function clear(): void
    {
        $this->session->forget(self::SESSION_KEY);
    }

    /**
     * @return array{customer_id: int, order_discount_amount: string, note: ?string, lines: list<array{variant_unit_id: int, quantity: int, manual_discount_amount: string}>}
     */
    public function getState(): array
    {
        /** @var array{customer_id?: int, order_discount_amount?: string, note?: ?string, lines?: list<array{variant_unit_id: int, quantity: int, manual_discount_amount: string}>}|null $raw */
        $raw = $this->session->get(self::SESSION_KEY);
        if ($raw === null) {
            $walkIn = $this->customers->walkIn();

            return [
                'customer_id' => $walkIn->id,
                'order_discount_amount' => '0.00',
                'note' => null,
                'lines' => [],
            ];
        }

        return [
            'customer_id' => $raw['customer_id'] ?? $this->customers->walkIn()->id,
            'order_discount_amount' => $raw['order_discount_amount'] ?? '0.00',
            'note' => $raw['note'] ?? null,
            'lines' => $raw['lines'] ?? [],
        ];
    }

    /**
     * @param  array{customer_id: int, order_discount_amount: string, note: ?string, lines: list<array{variant_unit_id: int, quantity: int, manual_discount_amount: string}>}  $state
     */
    private function putState(array $state): void
    {
        $this->session->put(self::SESSION_KEY, $state);
    }

    /**
     * @param  array{customer_id: int, order_discount_amount: string, note: ?string, lines: list<array{variant_unit_id: int, quantity: int, manual_discount_amount: string}>}  $state
     */
    private function quoteState(array $state): SaleQuoteData
    {
        $lines = array_map(
            fn (array $line): SaleLineInput => new SaleLineInput(
                variantUnitId: $line['variant_unit_id'],
                quantity: $line['quantity'],
                manualDiscountAmount: $line['manual_discount_amount'],
            ),
            $state['lines'],
        );

        return $this->sales->quote(new PlaceSaleRequest(
            channel: OrderChannel::POS,
            fulfilmentType: FulfilmentType::COUNTER,
            customerId: $state['customer_id'],
            paymentMethodCode: 'CASH',
            lines: $lines,
            orderDiscountAmount: $state['order_discount_amount'],
        ));
    }
}
