<?php

declare(strict_types=1);

namespace App\Modules\POS\Services;

use App\Modules\Admin\Contracts\AdminDirectory;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\DTOs\OrderData;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Payment\Contracts\PaymentProcessor;
use App\Modules\Payment\DTOs\PaymentData;
use App\Modules\Setting\Contracts\SettingReader;
use App\Shared\Support\BusinessTime;

final class PosOrderHistoryService
{
    public function __construct(
        private readonly OrderDirectory $orders,
        private readonly PaymentProcessor $payments,
        private readonly SettingReader $settings,
        private readonly AdminDirectory $admins,
        private readonly BusinessTime $time,
    ) {}

    /**
     * @param  array{q?: string|null, date_from?: string|null, date_to?: string|null, payment_status?: string|null, payment_method?: string|null}  $filters
     * @return list<OrderData>
     */
    public function listPosOrders(array $filters = []): array
    {
        $allPos = $this->orders->list([
            'q' => $filters['q'] ?? null,
            'channel' => OrderChannel::POS->value,
            'payment_status' => $filters['payment_status'] ?? null,
        ], limit: 200);

        $dateFrom = isset($filters['date_from']) && $filters['date_from'] !== '' ? $filters['date_from'] : null;
        $dateTo = isset($filters['date_to']) && $filters['date_to'] !== '' ? $filters['date_to'] : null;
        $method = isset($filters['payment_method']) && $filters['payment_method'] !== '' ? strtoupper($filters['payment_method']) : null;

        return array_values(array_filter($allPos, function (OrderData $order) use ($dateFrom, $dateTo, $method): bool {
            $localDate = $this->time->toDisplay($order->orderedAt)->format('Y-m-d');
            if ($dateFrom !== null && $localDate < $dateFrom) {
                return false;
            }
            if ($dateTo !== null && $localDate > $dateTo) {
                return false;
            }
            if ($method !== null && strtoupper($order->paymentMethodCode) !== $method) {
                return false;
            }

            return true;
        }));
    }

    /**
     * @return array{
     *     order: OrderData,
     *     payments: list<PaymentData>,
     *     store: array{name: string, phone: ?string, address: ?string, tax_code: ?string, footer: string},
     *     cashier_name: string
     * }|null
     */
    public function receiptData(int $orderId, string $fallbackAdminName = 'Nhân viên'): ?array
    {
        $order = $this->orders->find($orderId);
        if ($order === null || $order->channel !== OrderChannel::POS) {
            return null;
        }

        $cashierName = $fallbackAdminName;
        if ($order->statusHistories !== [] && $order->statusHistories[0]->actorName !== null) {
            $cashierName = $order->statusHistories[0]->actorName;
        } elseif ($order->statusHistories !== [] && $order->statusHistories[0]->actorId !== null) {
            $admin = $this->admins->find($order->statusHistories[0]->actorId);
            $cashierName = $admin !== null ? $admin->name : $fallbackAdminName;
        }

        return [
            'order' => $order,
            'payments' => $this->payments->listPayments(['order_id' => $order->id]),
            'store' => [
                'name' => $this->settings->string('store.name', 'Tạp Hóa'),
                'phone' => $this->settings->get('store.phone') ? (string) $this->settings->get('store.phone') : null,
                'address' => $this->settings->get('store.address') ? (string) $this->settings->get('store.address') : null,
                'tax_code' => $this->settings->get('store.tax_code') ? (string) $this->settings->get('store.tax_code') : null,
                'footer' => $this->settings->string('receipt.footer', 'Cảm ơn quý khách!'),
            ],
            'cashier_name' => $cashierName,
        ];
    }
}
