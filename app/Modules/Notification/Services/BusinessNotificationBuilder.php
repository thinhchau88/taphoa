<?php

declare(strict_types=1);

namespace App\Modules\Notification\Services;

use App\Modules\Credit\Events\DebtRepaymentRecorded;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Inventory\Contracts\StockQuery;
use App\Modules\Notification\DTOs\NotificationMessage;
use App\Modules\Notification\Enums\NotificationChannelCode;
use App\Modules\Notification\Enums\NotificationType;
use App\Modules\Order\Contracts\OrderDirectory;
use App\Modules\Order\DTOs\OrderData;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderStatus;
use App\Modules\Order\Events\OrderCancelled;
use App\Modules\Order\Events\OrderPaid;
use App\Modules\Order\Events\OrderPlaced;
use App\Modules\Order\Events\OrderStatusChanged;
use App\Modules\Payment\Events\PaymentFailed;
use App\Modules\Payment\Events\PaymentSucceeded;
use App\Modules\Payment\Events\RefundCreated;
use App\Modules\Product\Contracts\ProductCatalog;
use App\Modules\Setting\Contracts\SettingReader;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;

/**
 * Turns business events into notification messages (who gets what, on which channel).
 * It decides recipients and content only; delivery, retry and logging belong to NotificationService.
 *
 * Matrix (docs/email-integration.md): admins hear about new/paid online orders, cancellations and
 * refunds; customers hear about their own order and payment; Zalo is used for the paid-order alert to
 * admins and for order/payment updates to customers, and only when enabled in settings.
 */
final class BusinessNotificationBuilder
{
    public function __construct(
        private readonly OrderDirectory $orders,
        private readonly CustomerDirectory $customers,
        private readonly SettingReader $settings,
        private readonly BusinessTime $time,
        private readonly StockQuery $stock,
        private readonly ProductCatalog $products,
    ) {}

    /**
     * @return list<NotificationMessage>
     */
    public function orderPlaced(OrderPlaced $event): array
    {
        $order = $this->onlineOrder($event->orderId);
        if ($order === null) {
            return [];
        }

        $data = $this->orderData($order);
        $subject = "Đơn hàng mới {$order->code}";
        $ref = (string) $order->id;

        return [
            ...$this->adminEmail(NotificationType::ORDER_PLACED, $order, $subject, $data, $ref),
            ...$this->customerEmail(NotificationType::ORDER_PLACED, $order, "Chúng tôi đã nhận đơn hàng {$order->code}", $data, $ref),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    public function orderPaid(OrderPaid $event): array
    {
        $order = $this->onlineOrder($event->orderId);
        if ($order === null) {
            return [];
        }

        $data = $this->orderData($order);
        $ref = (string) $order->id;

        return [
            ...$this->adminEmail(NotificationType::ORDER_PAID, $order, "Đơn hàng {$order->code} đã thanh toán", $data, $ref),
            ...$this->adminZalo(NotificationType::ORDER_PAID, $order, $data, $ref),
            ...$this->customerEmail(NotificationType::ORDER_PAID, $order, "Đã nhận thanh toán đơn hàng {$order->code}", $data, $ref),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    public function orderStatusChanged(OrderStatusChanged $event): array
    {
        if ($event->toStatus === OrderStatus::CANCELLED->value) {
            return []; // OrderCancelled carries the reason and is handled separately
        }

        $order = $this->onlineOrder($event->orderId);
        if ($order === null) {
            return [];
        }

        $label = OrderStatus::tryFrom($event->toStatus)?->label() ?? $event->toStatus;
        $data = $this->orderData($order) + ['status' => $label];
        $ref = $order->id.':'.$event->toStatus;

        return [
            ...$this->customerEmail(NotificationType::ORDER_STATUS, $order, "Đơn hàng {$order->code}: {$label}", $data, $ref),
            ...$this->customerZalo(NotificationType::ORDER_STATUS, $order, $data, $ref),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    public function orderCancelled(OrderCancelled $event): array
    {
        $order = $this->onlineOrder($event->orderId);
        if ($order === null) {
            return [];
        }

        $data = $this->orderData($order) + ['status' => OrderStatus::CANCELLED->label(), 'reason' => $event->reason];
        $ref = (string) $order->id;

        return [
            ...$this->adminEmail(NotificationType::ORDER_CANCELLED, $order, "Đơn hàng {$order->code} đã bị hủy", $data, $ref),
            ...$this->customerEmail(NotificationType::ORDER_CANCELLED, $order, "Đơn hàng {$order->code} đã bị hủy", $data, $ref),
            ...$this->customerZalo(NotificationType::ORDER_CANCELLED, $order, $data, $ref),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    public function paymentSucceeded(PaymentSucceeded $event): array
    {
        $order = $event->orderId !== null ? $this->onlineOrder($event->orderId) : null;
        if ($order === null) {
            return []; // debt repayments and counter payments have their own receipts
        }

        $data = $this->orderData($order) + [
            'amount' => Money::fromDecimal($event->amount)->format(),
            'payment_method' => $event->methodCode,
            'payment_code' => $event->paymentCode,
        ];
        $ref = (string) $event->paymentId;

        return [
            ...$this->customerEmail(NotificationType::PAYMENT_CONFIRMED, $order, "Xác nhận thanh toán đơn hàng {$order->code}", $data, $ref),
            ...$this->customerZalo(NotificationType::PAYMENT_CONFIRMED, $order, $data, $ref),
        ];
    }

    /**
     * @return list<NotificationMessage>
     */
    public function paymentFailed(PaymentFailed $event): array
    {
        $order = $event->orderId !== null ? $this->onlineOrder($event->orderId) : null;
        if ($order === null) {
            return [];
        }

        $data = $this->orderData($order) + ['payment_method' => $event->methodCode, 'payment_code' => $event->paymentCode];

        return $this->customerEmail(NotificationType::PAYMENT_FAILED, $order, "Thanh toán đơn hàng {$order->code} chưa thành công", $data, (string) $event->paymentId);
    }

    /**
     * @return list<NotificationMessage>
     */
    public function refundRequired(RefundCreated $event): array
    {
        $order = $this->orders->find($event->orderId);
        if ($order === null) {
            return [];
        }

        $data = $this->orderData($order) + ['refund_code' => $event->refundCode, 'refund_amount' => Money::fromDecimal($event->amount)->format()];

        return $this->adminEmail(NotificationType::REFUND_REQUIRED, $order, "Cần hoàn tiền {$event->refundCode} (đơn {$order->code})", $data, (string) $event->refundId);
    }

    /**
     * @return list<NotificationMessage>
     */
    public function debtRepayment(DebtRepaymentRecorded $event): array
    {
        if (! $this->settings->bool('notification.email_enabled') || ! $this->settings->bool('notification.customer_email_enabled')) {
            return [];
        }

        $customer = $this->customers->find($event->customerId);
        if ($customer === null || $customer->isWalkIn || $customer->email === null || $customer->email === '') {
            return [];
        }

        $data = [
            'store_name' => $this->storeName(),
            'customer_name' => $customer->name,
            'amount' => Money::fromDecimal($event->amount)->format(),
            'balance' => Money::fromDecimal($event->newBalance)->format(),
            'date' => $this->time->formatDateTime($this->time->now()),
        ];

        return [$this->message(NotificationType::DEBT_REPAYMENT, NotificationChannelCode::EMAIL, 'CUSTOMER', $customer->email, null, 'Biên nhận thu nợ', $data, (string) $event->paymentId, 'payment', $event->paymentId)];
    }

    /**
     * Daily digest of low stock, expired and near-expiry batches for the admins.
     *
     * @return list<NotificationMessage>
     */
    public function stockDigest(): array
    {
        if (! $this->settings->bool('notification.email_enabled') || ! $this->settings->bool('notification.stock_alert_digest_enabled')) {
            return [];
        }

        $threshold = $this->settings->int('inventory.low_stock_threshold', 10);
        $days = $this->settings->int('inventory.near_expiry_warning_days', 30);
        $low = $this->stock->lowStockAlerts($threshold);
        $expiry = $this->stock->expiryAlerts($days);

        if ($low === [] && $expiry['expired'] === [] && $expiry['near_expiry'] === []) {
            return [];
        }

        $data = [
            'store_name' => $this->storeName(),
            'date' => $this->time->formatDate($this->time->now()),
            'threshold' => $threshold,
            'days' => $days,
            'low_stock' => array_map(fn ($s): array => ['name' => $this->unitName($s->productVariantUnitId), 'available' => $s->availableQuantity], array_slice($low, 0, 50)),
            'expired' => array_map(fn ($b): array => $this->batchLine($b), array_slice($expiry['expired'], 0, 50)),
            'near_expiry' => array_map(fn ($b): array => $this->batchLine($b), array_slice($expiry['near_expiry'], 0, 50)),
        ];

        $date = $this->time->businessDate();
        $messages = [];
        foreach ($this->adminEmailRecipients() as $email) {
            $messages[] = $this->message(NotificationType::STOCK_ALERT, NotificationChannelCode::EMAIL, 'ADMIN', $email, null, "Cảnh báo tồn kho & hạn dùng ngày {$data['date']}", $data, $date);
        }

        return $messages === []
            ? [$this->message(NotificationType::STOCK_ALERT, NotificationChannelCode::EMAIL, 'ADMIN', null, null, "Cảnh báo tồn kho & hạn dùng ngày {$data['date']}", $data, $date)]
            : $messages;
    }

    /**
     * @return array{name: string, batch: string, expires_on: string, quantity: int}
     */
    private function batchLine(object $b): array
    {
        return [
            'name' => $this->unitName($b->productVariantUnitId),
            'batch' => $b->batchCode,
            'expires_on' => $b->expiresOn !== null ? $this->time->formatDate($b->expiresOn) : '—',
            'quantity' => $b->onHandQuantity,
        ];
    }

    private function unitName(int $unitId): string
    {
        $unit = $this->products->findSellableUnit($unitId);

        return $unit === null ? "Đơn vị #{$unitId}" : trim($unit->productName.' '.($unit->variantName ?? '')).' ('.$unit->unitName.')';
    }

    private function onlineOrder(int $orderId): ?OrderData
    {
        $order = $this->orders->find($orderId);

        return $order !== null && $order->channel === OrderChannel::ONLINE ? $order : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function orderData(OrderData $order): array
    {
        return [
            'store_name' => $this->storeName(),
            'order_code' => $order->code,
            'customer_name' => $order->customerName,
            'customer_phone' => $order->customerPhone ?? '',
            'amount' => Money::fromDecimal($order->grandTotal)->format(),
            'status' => $order->status->label(),
            'payment_method' => $order->paymentMethodCode,
            'date' => $this->time->formatDateTime($order->orderedAt),
            'reason' => '',
            'admin_url' => route('admin.orders.show', $order->id),
            'track_url' => route('orders.track'),
        ];
    }

    private function storeName(): string
    {
        return $this->settings->string('store.name', 'Tạp Hóa');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<NotificationMessage>
     */
    private function adminEmail(NotificationType $type, OrderData $order, string $subject, array $data, string $ref): array
    {
        if (! $this->settings->bool('notification.email_enabled')) {
            return [];
        }

        $recipients = $this->adminEmailRecipients() ?: [null];

        return array_map(
            fn (?string $email): NotificationMessage => $this->message($type, NotificationChannelCode::EMAIL, 'ADMIN', $email, $order->id, $subject, $data, $ref),
            $recipients,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<NotificationMessage>
     */
    private function adminZalo(NotificationType $type, OrderData $order, array $data, string $ref): array
    {
        if (! $this->settings->bool('notification.zalo_enabled')) {
            return [];
        }

        $recipients = $this->csv($this->settings->string('notification.admin_zalo_phones')) ?: [null];

        return array_map(
            fn (?string $phone): NotificationMessage => $this->message($type, NotificationChannelCode::ZALO, 'ADMIN', $phone, $order->id, $type->label(), $data, $ref),
            $recipients,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<NotificationMessage>
     */
    private function customerEmail(NotificationType $type, OrderData $order, string $subject, array $data, string $ref): array
    {
        if (! $this->settings->bool('notification.email_enabled') || ! $this->settings->bool('notification.customer_email_enabled')
            || $order->isWalkIn || $order->customerEmail === null || $order->customerEmail === '') {
            return [];
        }

        return [$this->message($type, NotificationChannelCode::EMAIL, 'CUSTOMER', $order->customerEmail, $order->id, $subject, $data, $ref)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<NotificationMessage>
     */
    private function customerZalo(NotificationType $type, OrderData $order, array $data, string $ref): array
    {
        if (! $this->settings->bool('notification.zalo_enabled') || $order->isWalkIn || $order->customerPhone === null || $order->customerPhone === '') {
            return [];
        }

        return [$this->message($type, NotificationChannelCode::ZALO, 'CUSTOMER', $order->customerPhone, $order->id, $type->label(), $data, $ref)];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function message(NotificationType $type, NotificationChannelCode $channel, string $recipientType, ?string $recipient, ?int $orderId, string $subject, array $data, string $ref, ?string $relatedType = null, ?int $relatedId = null): NotificationMessage
    {
        return new NotificationMessage(
            type: $type,
            channel: $channel,
            recipientType: $recipientType,
            recipient: $recipient,
            orderId: $orderId,
            subject: $subject,
            data: $data,
            dedupeKey: mb_substr($type->value.':'.$channel->value.':'.($recipient ?? 'none').':'.$ref, 0, 190),
            relatedType: $relatedType,
            relatedId: $relatedId,
        );
    }

    /**
     * @return list<string>
     */
    private function adminEmailRecipients(): array
    {
        return array_values(array_filter(
            $this->csv($this->settings->string('notification.admin_emails')),
            fn (string $e): bool => filter_var($e, FILTER_VALIDATE_EMAIL) !== false,
        ));
    }

    /**
     * @return list<string>
     */
    private function csv(string $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\s]+/', $value) ?: []), fn (string $v): bool => $v !== '')));
    }
}
