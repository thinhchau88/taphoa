<?php

declare(strict_types=1);

namespace App\Modules\Order\Models;

use App\Modules\Order\Enums\FulfilmentType;
use App\Modules\Order\Enums\OrderChannel;
use App\Modules\Order\Enums\OrderDebtStatus;
use App\Modules\Order\Enums\OrderInventoryStatus;
use App\Modules\Order\Enums\OrderPaymentStatus;
use App\Modules\Order\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property OrderChannel $channel
 * @property FulfilmentType $fulfilment_type
 * @property int $customer_id
 * @property bool $is_walk_in
 * @property string $customer_name
 * @property string|null $customer_phone
 * @property string|null $customer_email
 * @property int|null $customer_group_id
 * @property string $customer_group_code
 * @property string $customer_group_name
 * @property int|null $price_list_id
 * @property string $price_list_code
 * @property string $price_list_name
 * @property string|null $delivery_recipient_name
 * @property string|null $delivery_phone
 * @property string|null $delivery_address
 * @property string|null $delivery_ward
 * @property string|null $delivery_district
 * @property string|null $delivery_province
 * @property OrderStatus $status
 * @property OrderPaymentStatus $payment_status
 * @property OrderInventoryStatus $inventory_status
 * @property OrderDebtStatus $debt_status
 * @property string $payment_method_code
 * @property string $items_subtotal
 * @property string $items_discount_total
 * @property string $order_discount_amount
 * @property string $shipping_fee
 * @property string $grand_total
 * @property string $paid_amount
 * @property string $refunded_amount
 * @property string $returned_amount
 * @property string $credit_amount
 * @property string $cost_total
 * @property string|null $note
 * @property string|null $cancellation_reason
 * @property string|null $idempotency_key
 * @property CarbonImmutable $ordered_at
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $shipped_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $payment_expires_at
 * @property string|null $revenue_date
 * @property int|null $created_by_admin_id
 * @property int|null $cancelled_by_admin_id
 */
class Order extends Model
{
    protected $table = 'orders';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => OrderChannel::class,
            'fulfilment_type' => FulfilmentType::class,
            'is_walk_in' => 'boolean',
            'status' => OrderStatus::class,
            'payment_status' => OrderPaymentStatus::class,
            'inventory_status' => OrderInventoryStatus::class,
            'debt_status' => OrderDebtStatus::class,
            'ordered_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'shipped_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'payment_expires_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    /**
     * @return HasMany<OrderStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class, 'order_id')->orderBy('id');
    }
}
